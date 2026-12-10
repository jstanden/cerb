<?php
/***********************************************************************
| Cerb(tm) developed by Webgroup Media, LLC.
|-----------------------------------------------------------------------
| All source code & content (c) Copyright 2002-2019, Webgroup Media LLC
|   unless specifically noted otherwise.
|
| This source code is released under the Devblocks Public License.
| The latest version of this license can be found here:
| http://cerb.ai/license
|
| By using this software, you acknowledge having read this license
| and agree to be bound thereby.
| ______________________________________________________________________
|	http://cerb.ai	    http://webgroup.media
***********************************************************************/

class Controller_Portal extends DevblocksControllerExtension {
	const ID = 'core.controller.portal';
	
	/**
	 * @param DevblocksHttpRequest $request
	 * @return DevblocksHttpResponse $response
	 */
	function handleRequest(DevblocksHttpRequest $request) {
		$stack = $request->path;
		
		DevblocksPlatform::services()->http()->setHeader(
			'Content-Security-Policy',
			"default-src 'self'; img-src 'self'; script-src 'self'; style-src 'self'; object-src 'none';"
		);
		
		$tpl = DevblocksPlatform::services()->template();
		$url_writer = DevblocksPlatform::services()->url();
		
		// Globals for Community Tool template scope
		$translate = DevblocksPlatform::getTranslationService();
		$tpl->assign('translate', $translate);
		
		array_shift($stack); // portal
		$uri = array_shift($stack); // xxxxxxxx
		
		// Allow portal aliases
		
		if(false == ($tool = DAO_CommunityTool::getByCode($uri)))
			DevblocksPlatform::dieWithHttpError("Portal not found.", 404);
		
		$code = $tool->code;
		$request->path[1] = $code;
		
		ChPortalHelper::setPortal($tool);
		
		// Resource proxy
		if(current($stack) == 'resource') {
			$resource_request = new DevblocksHttpRequest($stack);
			$controller = new Controller_Resource();
			$controller->handleRequest($resource_request);
		}
		
		// Allow direct use of /portal URLs
		
		$proxy_type = ($_SERVER['HTTP_DEVBLOCKSPROXYTYPE'] ?? null) ?: (($_SERVER['HTTP_DEVBLOCKSPROXYHOST'] ?? null) ? 'portal' : 'app');
		
		switch($proxy_type) {
			case 'app':
				if(!isset($_SERVER['HTTP_DEVBLOCKSPROXYHOST'])) {
					$_SERVER['HTTP_DEVBLOCKSPROXYHOST'] = DevblocksPlatform::getHostname();
				}
				
				if(!isset($_SERVER['HTTP_DEVBLOCKSPROXYSSL'])) {
					$_SERVER['HTTP_DEVBLOCKSPROXYSSL'] = $url_writer->isSSL(false) ? 1 : 0;
				}
				
				if(!isset($_SERVER['HTTP_DEVBLOCKSPROXYBASE'])) {
					$_SERVER['HTTP_DEVBLOCKSPROXYBASE'] = rtrim($url_writer->writeNoProxy('c=portal&code=' . $tool->uri), '/');
				}
				break;
		}
		
		// Routing

		if(false == ($manifest = DevblocksPlatform::getExtension($tool->extension_id,false,true)))
			DevblocksPlatform::dieWithHttpError("Portal extension not found.", 404);
		
		if(DEVELOPMENT_MODE) {
			$tool = $manifest->createInstance();
		} else {
			@$tool = $manifest->createInstance();
		}
		
		if(!is_null($tool)) { /* @var $app Extension_CommunityPortal */
			$delegate_request = new DevblocksHttpRequest($stack);
			$delegate_request->csrf_token = $request->csrf_token;
			return $tool->handleRequest($delegate_request);
		}
	}
	
	/**
	 * @param DevblocksHttpResponse $response
	 */
	function writeResponse(DevblocksHttpResponse $response) {
		$stack = $response->path;
		
		$tpl = DevblocksPlatform::services()->template();

		// Globals for Community Tool template scope
		$translate = DevblocksPlatform::getTranslationService();
		$tpl->assign('translate', $translate);
		
		array_shift($stack); // portal
		$code = array_shift($stack); // xxxxxxxx

		if(null != ($tool = DAO_CommunityTool::getByCode($code))) {
			// [TODO] Don't double instance any apps (add instance registry to ::getExtension?)
			$manifest = DevblocksPlatform::getExtension($tool->extension_id,false,true);
			if(null != ($tool = $manifest->createInstance())) { /* @var $app Extension_CommunityPortal */
				$tool->writeResponse(new DevblocksHttpResponse($stack));
			}
		} else {
			DevblocksPlatform::dieWithHttpError("Tool not found.", 404);
		}
	}
};

class ChPortalHelper {
	static private $_portal = null;
	static private $_session_id = null;
	static private $_sessions_cache = [];
	
	/**
	 * 
	 * @return Model_CommunityTool|NULL
	 */
	public static function getPortal() {
		return self::$_portal;
	}
	
	public static function setPortal(Model_CommunityTool $portal) {
		self::$_portal = $portal;
	}
	
	public static function getCode() {
		if(!($portal = self::getPortal()))
			return null;
		
		return $portal->code;
	}
	
	/**
	 * @return Model_CommunitySession|false
	 */
	public static function getSession() {
		$session_id = self::$_session_id;
		
		if(!($portal = self::$_portal))
			return false;
		
		if(empty($session_id)) {
			$cookie_name = 'CerbPortal' . $portal->code;
			$session_id = DevblocksPlatform::importGPC($_COOKIE[$cookie_name] ?? null,'string','');
			
			// Only resume a session this server issued. An unknown ID (expired, or chosen by the client) is
			// replaced with a fresh one rather than adopted.
			if($session_id && !DAO_CommunitySession::exists($session_id, $portal->id))
				$session_id = '';
			
			if(empty($session_id)) {
				$session_id = self::_generateSessionId();
				self::_setSessionCookie($portal, $session_id);
			}
			
			if(empty($session_id))
				return false;
			
			self::$_session_id = $session_id;
		}
		
		$cache_key = sha1($session_id.':'.$portal->id);
		
		// Did we cache the lookup?
		if(!array_key_exists($cache_key, self::$_sessions_cache)) {
			$session = DAO_CommunitySession::get($session_id, $portal->id);
		
			// Cache it
			self::$_sessions_cache[$cache_key] = $session;
		}
		
		return self::$_sessions_cache[$cache_key];
	}
	
	/**
	 * Move a session to a new ID and CSRF token, keeping its data, and send the new cookie. Called when the
	 * session's signed-in contact changes, so an ID known before sign-in is worthless after it.
	 */
	public static function rotateSession(Model_CommunitySession $session) : bool {
		if(!($portal = self::$_portal) || $portal->id != $session->portal_id)
			return false;
		
		$old_session_id = $session->session_id;
		$new_session_id = self::_generateSessionId();
		$new_csrf_token = CerberusApplication::generatePassword(128);
		
		if(!DAO_CommunitySession::rotate($old_session_id, $new_session_id, $session->portal_id, $new_csrf_token))
			return false;
		
		$session->session_id = $new_session_id;
		$session->csrf_token = $new_csrf_token;
		$session->nonce = sha1($new_csrf_token);
		
		self::$_session_id = $new_session_id;
		unset(self::$_sessions_cache[sha1($old_session_id.':'.$portal->id)]);
		self::$_sessions_cache[sha1($new_session_id.':'.$portal->id)] = $session;
		
		self::_setSessionCookie($portal, $new_session_id);
		
		return true;
	}
	
	private static function _generateSessionId() : string {
		return bin2hex(random_bytes(20));
	}
	
	private static function _setSessionCookie(Model_CommunityTool $portal, string $session_id) : void {
		$url_writer = DevblocksPlatform::services()->url();
		
		setcookie(
			'CerbPortal' . $portal->code,
			$session_id,
			[
				'expires' => 0,
				'path' => $url_writer->write('',false,true),
				'domain' => '',
				'secure' => $url_writer->isSSL(),
				'httponly' => true,
				'samesite' => 'Lax',
			]
		);
	}
};