<?php
/***********************************************************************
| Cerb(tm) developed by Webgroup Media, LLC.
|-----------------------------------------------------------------------
| All source code & content (c) Copyright 2002-2026, Webgroup Media LLC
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
/*
 * IMPORTANT LICENSING NOTE from your friends at Cerb
 *
 * Sure, it would be really easy to just cheat and edit this file to use
 * Cerb without paying for a license.  We trust you anyway.
 *
 * It takes a significant amount of time and money to develop, maintain,
 * and support high-quality enterprise software with a dedicated team.
 * For Cerb's entire history we've avoided taking money from outside
 * investors, and instead we've relied on actual sales from satisfied
 * customers to keep the project running.
 *
 * We've never believed in hiding our source code out of paranoia over not
 * getting paid.  We want you to have the full source code and be able to
 * make the tweaks your organization requires to get more done -- despite
 * having less of everything than you might need (time, people, money,
 * energy).  We shouldn't be your bottleneck.
 *
 * As a legitimate license owner, your feedback will help steer the project.
 * We'll also prioritize your issues, and work closely with you to make sure
 * your teams' needs are being met.
 *
 * - Jeff Standen and Dan Hildebrandt
 *	 Founders at Webgroup Media LLC; Developers of Cerb
 */

class UmScApp extends Extension_CommunityPortal {
	const PARAM_PAGE_TITLE = 'common.page_title';
	const PARAM_LOGO_URL = 'common.logo_url';
	const PARAM_FAVICON_URL = 'common.favicon_url';
	const PARAM_DEFAULT_LOCALE = 'common.locale';
	const PARAM_LOGIN_EXTENSIONS = 'common.login_extensions';
	const PARAM_SECURITY_CSP_IMG_SRC = 'security.csp_img_src';
	const PARAM_VISIBLE_MODULES = 'common.visible_modules';
	const PARAM_USER_STYLESHEET = 'common.user_stylesheet';
	const PARAM_USER_STYLESHEET_UPDATED_AT = 'common.user_stylesheet_updated_at';
	
	const SESSION_CAPTCHA = 'write_captcha';
	
	/**
	 * Whether a module (by URI) is visible to the current visitor of this portal.
	 */
	public static function isModuleVisible(string $module_uri) : bool {
		return array_key_exists($module_uri, self::_getModules(true) ?: []);
	}
	
	private static function _getModules($visible_only=false) {
		static $_all_modules = null;
		static $_visible_modules = null;
		
		// Lazy load
		if(null == $_all_modules) {
			$umsession = ChPortalHelper::getSession();
			$active_contact = $umsession->getActiveContact();
			
			$modules = DevblocksPlatform::getExtensions('usermeet.sc.controller', true);
			$visible_modules = DAO_CommunityToolProperty::getJson(ChPortalHelper::getCode(), self::PARAM_VISIBLE_MODULES, '');
			
			if(is_array($visible_modules))
			uasort($modules, function($a, $b) use ($visible_modules) {
				$a_idx = array_search($a->id, array_keys($visible_modules));
				$b_idx = array_search($b->id, array_keys($visible_modules));
				
				if($a_idx === false)
					return 1;
				
				if($b_idx === false)
					return -1;
				
				if($a_idx == $b_idx)
					return 0;
				
				return ($a_idx < $b_idx) ? -1 : 1;
			});
			
			foreach($modules as $module_id => $module) {  /* @var $module Extension_UmScController */
				if(empty($module) || !$module instanceof Extension_UmScController)
					continue;
				
				$module_uri = $module->manifest->params['uri'] ?? null;

				$_all_modules[$module_uri] = $module;
				
				if(isset($visible_modules[$module_id])) {
					$visibility = $visible_modules[$module_id];
					
					// Disabled
					if(0==strcmp($visibility, '2'))
						continue;
	
					// Must be logged in
					if(0==strcmp($visibility, '1') && empty($active_contact))
						continue;
					
					if($module->isVisible())
						$_visible_modules[$module_uri] = $module;
				}
			}
		}
		
		return $visible_only ? $_visible_modules : $_all_modules;
	}
	
	public static function getLoginExtensions($as_instances=false) {
		$login_extensions = DevblocksPlatform::getExtensions('usermeet.login.authenticator', $as_instances);
		DevblocksPlatform::sortObjects($login_extensions, 'name');
		return $login_extensions;
	}
	
	public static function getLoginExtensionsEnabled($instance_id, $as_instances=false) {
		$login_extensions = self::getLoginExtensions($as_instances);
		
		$enabled = [];

		if(null != ($str = DAO_CommunityToolProperty::get($instance_id, self::PARAM_LOGIN_EXTENSIONS, ''))) {
			$ids = explode(',', $str);
			foreach($ids as $id) {
				if(isset($login_extensions[$id]))
					$enabled[$id] = $login_extensions[$id];
			}
		}
		
		return $enabled;
	}
	
	/**
	 * @param string $instance_id
	 * @param bool $as_instance
	 * @return Extension_ScLoginAuthenticator
	 */
	public static function getLoginExtensionActive($instance_id, $as_instance=true) {
		$umsession = ChPortalHelper::getSession();
		$enabled = self::getLoginExtensionsEnabled($instance_id);
		
		$login_method = $umsession->getProperty('login_method', '');
		$manifest = null;

		// If we have a preference cookied, return it
		if(isset($enabled[$login_method]))
			$manifest = $enabled[$login_method];

		// Otherwise try to default to email+pass
		if(empty($manifest) && isset($enabled['sc.login.auth.default']))
			$manifest = $enabled['sc.login.auth.default'];
			
		// If all else fails, return the first enabled login handler
		if(empty($manifest))
			$manifest = array_shift($enabled);

		if(empty($manifest))
			return NULL;
			
		if($as_instance)
			return $manifest->createInstance();
		else
			return $manifest;
	}
	
	public function handleRequest(DevblocksHttpRequest $request) {
		$stack = $request->path;
		$module_uri = strval(array_shift($stack));
		
		$umsession = ChPortalHelper::getSession();
		
		// CSRF checking
		
		// If we are running a controller action, or any write (actions can also be in the URL path)...
		if(isset($_REQUEST['c']) || isset($_REQUEST['a']) || in_array(DevblocksPlatform::getHttpMethod(), ['POST', 'PUT', 'PATCH', 'DELETE'])) {
			
			// ...and we're not in DEVELOPMENT_MODE
			if(!DEVELOPMENT_MODE_ALLOW_CSRF) {
			
				// ...and the CSRF token is invalid for this session, freak out
				if(!$umsession->csrf_token || !hash_equals($umsession->csrf_token, (string) ($request->csrf_token ?? ''))) {
					//$referer = $_SERVER['HTTP_REFERER'] ?? null;
					//@$remote_addr = DevblocksPlatform::getClientIp();
					
					//error_log(sprintf("[Cerb/Security] Possible CSRF attack from IP %s using referrer %s", $remote_addr, $referer), E_USER_WARNING);
					DevblocksPlatform::dieWithHttpError("Access denied", 403);
				}
			}
		}
		
		// Set locale in scope
		$default_locale = DAO_CommunityToolProperty::get(ChPortalHelper::getCode(), self::PARAM_DEFAULT_LOCALE, 'en_US');
		DevblocksPlatform::setLocale($default_locale);
		
		switch($module_uri) {
			default:
				$modules = $this->_getModules();
				$visible_modules = $this->_getModules(true);
				$controller = null;
				
				if(isset($modules[$module_uri])) {
					$controller = $modules[$module_uri];
					
					// Configurable modules only handle requests when visible to this visitor
					if($controller->hasOption('configurable') && !isset($visible_modules[$module_uri]))
						$controller = null;
				}
				
				array_unshift($stack, $module_uri);
				
				if(!is_null($controller))
					$controller->handleRequest(new DevblocksHttpRequest($stack));
					
				break;
		}
	}
	
	public function writeResponse(DevblocksHttpResponse $response) {
		$stack = $response->path;
		
		$tpl = DevblocksPlatform::services()->templateSandbox();
		
		$umsession = ChPortalHelper::getSession();
		$tpl->assign('session', $umsession);

		// Per-request nonce for inline <script> blocks (script-src in the CSP below)
		$nonce = DevblocksPlatform::getRequestNonce();
		$tpl->assign('nonce', $nonce);

		$tpl->assign('portal_code', ChPortalHelper::getCode());
		
		$page_title = DAO_CommunityToolProperty::get(ChPortalHelper::getCode(), self::PARAM_PAGE_TITLE, 'Support Center');
		$tpl->assign('page_title', $page_title);
		
		$logo_url = DAO_CommunityToolProperty::get(ChPortalHelper::getCode(), self::PARAM_LOGO_URL, null);
		$tpl->assign('logo_url', $logo_url);
		
		$favicon_url = DAO_CommunityToolProperty::get(ChPortalHelper::getCode(), self::PARAM_FAVICON_URL, null);
		$tpl->assign('favicon_url', $favicon_url);

		$user_stylesheet_updated_at = DAO_CommunityToolProperty::get(ChPortalHelper::getCode(), self::PARAM_USER_STYLESHEET_UPDATED_AT, 0);
		$tpl->assign('user_stylesheet_updated_at', $user_stylesheet_updated_at);

		$visible_modules = DAO_CommunityToolProperty::getJson(ChPortalHelper::getCode(), self::PARAM_VISIBLE_MODULES, '');
		$tpl->assign('visible_modules', $visible_modules);
		
		$active_contact = $umsession->getActiveContact();
		$tpl->assign('active_contact', $active_contact);

		$login_extensions_enabled = UmScApp::getLoginExtensionsEnabled(ChPortalHelper::getCode());
		$tpl->assign('login_extensions_enabled', $login_extensions_enabled);
		
		// Re-checked here too, so a value saved before validation can't add CSP directives
		$security_csp_img_srcs = array_filter(
			DevblocksPlatform::parseCrlfString(
				DAO_CommunityToolProperty::get(ChPortalHelper::getCode(), self::PARAM_SECURITY_CSP_IMG_SRC, null)
			),
			fn($url) => self::isValidCspSource($url)
		);
		
		DevblocksPlatform::services()->http()->setHeader(
			'Content-Security-Policy',
			sprintf(
				"default-src 'self'; img-src 'self' data: %s; script-src 'self' 'nonce-%s'; style-src 'self' 'unsafe-inline'; object-src 'none';",
				$security_csp_img_srcs ? implode(' ', $security_csp_img_srcs) : '',
				$nonce,
			)
		);
		
		$module_uri = strval(array_shift($stack));
		
		switch($module_uri) {
			case 'css':
				$controller = new UmScCssController(null);
				$controller->handleRequest(new DevblocksHttpRequest($stack));
				break;
				
			case 'rss':
				// A feed is only served when its module is visible to this visitor
				$visible_modules = $this->_getModules(true);
				
				if(!isset($visible_modules[strval($stack[0] ?? '')]))
					DevblocksPlatform::dieWithHttpError(null, 404);
				
				$controller = new UmScRssController(null);
				$controller->handleRequest(new DevblocksHttpRequest($stack));
				break;
				
			case 'captcha':
				$bgcolor = array_fill(0, 3, mt_rand(120,240));
				
				DevblocksPlatform::services()->http()
					->setHeader('Cache-Control', 'no-cache, must-revalidate')
					->setHeader('Content-Type', 'image/jpeg')
					->setHeader('Pragma', 'no-cache')
				;

				// Get CAPTCHA secret passphrase
				$phrase = CerberusApplication::generatePassword(4);
				$umsession->setProperty(UmScApp::SESSION_CAPTCHA, $phrase);
				
				if(!($im = imagecreate(mt_rand(140,160), mt_rand(75,85))))
					DevblocksPlatform::dieWithHttpError(null, 500);
				
				imagecolorallocate($im, $bgcolor[0], $bgcolor[1], $bgcolor[2]);
				$font = DEVBLOCKS_PATH . 'resources/font/Oswald-Bold.ttf';
				
				foreach(str_split($phrase) as $i => $c) {
					$text_color = imagecolorallocate($im, mt_rand(0,75),mt_rand(0,75),mt_rand(0,75));
					imagettftext($im, mt_rand(25,30), mt_rand(-15,15), 25*($i+1), 55+mt_rand(-10,10), $text_color, $font, $c);
				}
				
				imagejpeg($im,null,85);
				unset($im);
				exit;
			
			default:
				// Build the menu
				$all_modules = $this->_getModules(false);
				$visible_modules = $this->_getModules(true);
				
				$menu_modules = array();
				if(is_array($visible_modules))
				foreach($visible_modules as $uri => $module) {
					// Must be menu renderable
					if(!empty($module->manifest->params['menu_title']) && !empty($uri)) {
						$menu_modules[$uri] = $module;
					}
				}
				$tpl->assign('menu', $menu_modules);

				// If asking for a module that requires auth, redirect to login (if enabled)
				if(!isset($visible_modules[$module_uri]) && isset($all_modules[$module_uri]) && isset($visible_modules['login'])) {
					$umsession->setProperty('login.original_path', implode('/',$response->path));
					DevblocksPlatform::redirect(new DevblocksHttpResponse(array('login')));
					
				// Display the visible module
				} elseif(isset($visible_modules[$module_uri])) {
					$controller = $visible_modules[$module_uri];
					
				} else {
					// First menu item
					$controller = reset($menu_modules);
				}

				array_unshift($stack, $module_uri);
				$tpl->assign('module', $controller);
				$tpl->assign('module_response', new DevblocksHttpResponse($stack));
				
				try {
					$tpl->display('devblocks:cerberusweb.support_center:portal_' . ChPortalHelper::getCode() . ':support_center/index.tpl');
				} catch (Exception $e) {
					DevblocksPlatform::logError($e->getMessage());
				}
				break;
		}
	}
	
	public function configure(Model_CommunityTool $portal) {
		$tpl = DevblocksPlatform::services()->template();
		
		$config_tab = DevblocksPlatform::importGPC($_REQUEST['config_tab'] ?? null, 'string', '');
		
		$tpl->assign('portal', $portal);
		
		switch($config_tab) {
			case '':
				$modules = Extension_UmScController::getAll(false, ['configurable']);

				$config_tabs = [];

				foreach($modules as $module) {
					$config_tabs[$module->params['uri']] = DevblocksPlatform::translateCapitalized($module->params['menu_title']);
				}
				
				asort($config_tabs);
				
				$config_tabs = array_merge(['website' => 'Website'], $config_tabs);
				
				$tpl->assign('config_tabs', $config_tabs);
				
				$tpl->display("devblocks:cerberusweb.support_center::portal/sc/profile/tabs/configuration.tpl");
				break;
			
			case 'website':
				$this->_profileRenderConfigTabWebsite($portal);
				break;

			default:
				if(false != ($controller = Extension_UmScController::getByUri($config_tab, true))) {
					$controller->configure($portal);
				}
		}
	}
	
	function saveConfiguration(Model_CommunityTool $portal) {
		$portal_id = DevblocksPlatform::importGPC($_POST['portal_id'] ?? null, 'integer', 0);
		$config_tab = DevblocksPlatform::importGPC($_POST['config_tab'] ?? null, 'string', '');
		
		if(false == ($active_worker = CerberusApplication::getActiveWorker()))
			DevblocksPlatform::dieWithHttpError('', 403);

		if(!Context_CommunityTool::isWriteableByActor($portal, $active_worker))
			DevblocksPlatform::dieWithHttpError('', 403);
		
		switch($config_tab) {
			case 'website':
				$this->_profileSaveConfigTabWebsite($portal);
				break;

			default:
				if(($controller = Extension_UmScController::getByUri($config_tab, true))) {
					$controller->saveConfiguration($portal);
				}
				break;
		}
	}
	
	private function _profileRenderConfigTabWebsite(Model_CommunityTool $portal) {
		$tpl = DevblocksPlatform::services()->template();
		$tpl->assign('portal', $portal);

		// Locales
		
		$default_locale = DAO_CommunityToolProperty::get($portal->code, self::PARAM_DEFAULT_LOCALE, 'en_US');
		$tpl->assign('default_locale', $default_locale);
		
		$locales = DAO_Translation::getDefinedLangCodes();
		$tpl->assign('locales', $locales);
		
		// Personalization

		$page_title = DAO_CommunityToolProperty::get($portal->code, self::PARAM_PAGE_TITLE, 'Support Center');
		$tpl->assign('page_title', $page_title);
		
		$logo_url = DAO_CommunityToolProperty::get($portal->code, self::PARAM_LOGO_URL, null);
		$tpl->assign('logo_url', $logo_url);
		
		$favicon_url = DAO_CommunityToolProperty::get($portal->code, self::PARAM_FAVICON_URL, null);
		$tpl->assign('favicon_url', $favicon_url);

		$security_csp_img_src = DAO_CommunityToolProperty::get($portal->code, self::PARAM_SECURITY_CSP_IMG_SRC, null);
		$tpl->assign('security_csp_img_src', $security_csp_img_src);

		// Stylesheet

		$user_stylesheet = DAO_CommunityToolProperty::get($portal->code, self::PARAM_USER_STYLESHEET, '');
		$tpl->assign('user_stylesheet', $user_stylesheet);

		// Modules

		$visible_modules = DAO_CommunityToolProperty::getJson($portal->code, self::PARAM_VISIBLE_MODULES, '');
		$tpl->assign('visible_modules', $visible_modules);
		
		$all_modules = DevblocksPlatform::getExtensions('usermeet.sc.controller', true);
		$modules = array();
		
		// Sort the enabled modules first, in order.
		if(is_array($visible_modules))
		foreach($visible_modules as $module_id => $visibility) {
			if(!isset($all_modules[$module_id]))
				continue;
			
			$module = $all_modules[$module_id];
			$modules[$module_id] = $module;
			unset($all_modules[$module_id]);
		}
		
		// Append the unused modules
		if(is_array($all_modules))
		foreach($all_modules as $module_id => $module) {
			$modules[$module_id] = $module;
			$modules = array_merge($modules, $all_modules);
		}
		
		$tpl->assign('modules', $modules);
		$tpl->display("devblocks:cerberusweb.support_center::portal/sc/profile/tabs/configuration/website.tpl");
	}
	
	/**
	 * A CSP source must be a single URL. Separators, whitespace and quotes would let an entry end the
	 * `img-src` directive and add others (e.g. `https://example.com/;script-src ...`).
	 */
	public static function isValidCspSource(string $url) : bool {
		if(preg_match('#[;,\s\'"]#', $url))
			return false;
		
		return (bool) DevblocksPlatform::services()->validation()->validators()->url()($url);
	}
	
	private function _profileSaveConfigTabWebsite(Model_CommunityTool $portal) {
		$aVisibleModules = DevblocksPlatform::importGPC($_POST['visible_modules'] ?? null, 'array', []);
		$aIdxModules = DevblocksPlatform::importGPC($_POST['idx_modules'] ?? null, 'array', []);
		$sPageTitle = DevblocksPlatform::importGPC($_POST['page_title'] ?? null, 'string','Contact Us');
		$logo_url = DevblocksPlatform::importGPC($_POST['logo_url'] ?? null, 'string',null);
		$favicon_url = DevblocksPlatform::importGPC($_POST['favicon_url'] ?? null, 'string',null);
		$security_csp_img_src = DevblocksPlatform::importGPC($_POST['security_csp_img_src'] ?? null, 'string',null);
		
		// Modules (toggle + sort)
		$aEnabledModules = array();
		foreach($aVisibleModules as $idx => $visible) {
			// If not hidden
			if(0 != strcmp($aVisibleModules[$idx],'2'))
				$aEnabledModules[$aIdxModules[$idx]] = $aVisibleModules[$idx];
		}
			
		DAO_CommunityToolProperty::setJson($portal->code, self::PARAM_VISIBLE_MODULES, $aEnabledModules);
		DAO_CommunityToolProperty::set($portal->code, self::PARAM_PAGE_TITLE, $sPageTitle);
		
		// [TODO] Validate these URLs
		DAO_CommunityToolProperty::set($portal->code, self::PARAM_LOGO_URL, $logo_url);
		DAO_CommunityToolProperty::set($portal->code, self::PARAM_FAVICON_URL, $favicon_url);
		
		// Validate as URLs
		if($security_csp_img_src) {
			$security_csp_img_src = array_filter(
				DevblocksPlatform::parseCrlfString($security_csp_img_src),
				fn($url) => self::isValidCspSource($url),
			);
			
			$security_csp_img_src = implode("\n", $security_csp_img_src);
		}
		
		DAO_CommunityToolProperty::set($portal->code, self::PARAM_SECURITY_CSP_IMG_SRC, $security_csp_img_src);

		// Stylesheet
		$user_stylesheet = DevblocksPlatform::importGPC($_POST['user_stylesheet'] ?? null, 'string', '');
		$user_stylesheet_updated_at = $user_stylesheet ? time() : 0;
		DAO_CommunityToolProperty::set($portal->code, self::PARAM_USER_STYLESHEET, $user_stylesheet);
		DAO_CommunityToolProperty::set($portal->code, self::PARAM_USER_STYLESHEET_UPDATED_AT, $user_stylesheet_updated_at);

		// Default Locale
		$sDefaultLocale = DevblocksPlatform::importGPC($_POST['default_locale'] ?? null, 'string','en_US');
		DAO_CommunityToolProperty::set($portal->code, self::PARAM_DEFAULT_LOCALE, $sDefaultLocale);
	}
};

class UmScLoginAuthenticator extends Extension_ScLoginAuthenticator {
	public function renderConfigForm(Model_CommunityTool $instance) {
		$tpl = DevblocksPlatform::services()->template();

		$params = DAO_CommunityToolProperty::getAllByTool($instance->code);
		$tpl->assign('params', $params);
		
		$tpl->display('devblocks:cerberusweb.support_center::portal/sc/profile/tabs/configuration/login/config.tpl');
	}
	
	public function saveConfiguration(Model_CommunityTool $instance) {
		$params = DevblocksPlatform::importGPC($_POST['params'] ?? null, 'array',[]);
		
		$value = intval($params['auth_register_disabled'] ?? null);
		DAO_CommunityToolProperty::set($instance->code, 'auth.register.disabled', $value);
		
		$value = intval($params['auth_recover_disabled'] ?? null);
		DAO_CommunityToolProperty::set($instance->code, 'auth.recover.disabled', $value);
	}
	
	public function invoke(string $action) {
		switch($action) {
			case 'authenticate':
				return $this->_portalAction_authenticate();
			case 'doRecover':
				return $this->_portalAction_doRecover();
			case 'doRegister':
				return $this->_portalAction_doRegister();
			case 'doRegisterConfirm':
				return $this->_portalAction_doRegisterConfirm();
			case 'recoverAccount':
				return $this->_portalAction_recoverAccount();
		}
		return false;
	}
	
	function writeResponse(DevblocksHttpResponse $response) {
		$tpl = DevblocksPlatform::services()->templateSandbox();
		
		$stack = $response->path;
		@$module = array_shift($stack);
		
		$params = DAO_CommunityToolProperty::getAllByTool(ChPortalHelper::getCode());
		$tpl->assign('params', $params);
		
		switch($module) {
			case 'register':
				if($params['auth.register.disabled'] ?? 0)
					DevblocksPlatform::dieWithHttpError(null, 404);
				
				if(isset($stack[0]) && 0==strcasecmp('confirm',$stack[0])) {
					$tpl->display("devblocks:cerberusweb.support_center:portal_".ChPortalHelper::getCode().":support_center/login/default/register_confirm.tpl");
				} else {
					$tpl->display("devblocks:cerberusweb.support_center:portal_".ChPortalHelper::getCode().":support_center/login/default/register.tpl");
				}
				break;
			case 'forgot':
				if($params['auth.recover.disabled'] ?? 0)
					DevblocksPlatform::dieWithHttpError(null, 404);
				
				if(isset($stack[0]) && 0==strcasecmp('confirm',$stack[0])) {
					$tpl->display("devblocks:cerberusweb.support_center:portal_".ChPortalHelper::getCode().":support_center/login/default/forgot_confirm.tpl");
				} else {
					$tpl->display("devblocks:cerberusweb.support_center:portal_".ChPortalHelper::getCode().":support_center/login/default/forgot.tpl");
				}
				break;
			default:
				$tpl->display("devblocks:cerberusweb.support_center:portal_".ChPortalHelper::getCode().":support_center/login/default/login.tpl");
				break;
		}
	}
	
	private function _portalAction_doRegister() {
		$tpl = DevblocksPlatform::services()->templateSandbox();
		$umsession = ChPortalHelper::getSession();
		
		if('POST' != DevblocksPlatform::getHttpMethod())
			DevblocksPlatform::dieWithHttpError(null, 405);
		
		if(DAO_CommunityToolProperty::get(ChPortalHelper::getCode(), 'auth.register.disabled', 0))
			DevblocksPlatform::dieWithHttpError(null, 404);
		
		$email = DevblocksPlatform::importGPC($_POST['email'] ?? null, 'string','');
		$given_captcha = DevblocksPlatform::importGPC($_REQUEST['captcha'] ?? null,'string','');
		$stored_captcha = $umsession->getProperty(UmScApp::SESSION_CAPTCHA, '');
		
		// Clear the CAPTCHA after comparison
		$umsession->setProperty(UmScApp::SESSION_CAPTCHA, null);
		
		try {
			// Check CAPTCHA first, so account lookups below can't be repeated without solving it
			if(!$stored_captcha || !$given_captcha || 0 != strcasecmp($stored_captcha, $given_captcha))
				throw new Exception_DevblocksValidationError("Your text did not match the image.");
			
			// Validate: exactly one address
			$invalid_addresses = [];
			$addresses_parsed = CerberusMail::parseRfcAddresses($email, false, $invalid_addresses);
			
			if(!is_array($addresses_parsed) || 1 != count($addresses_parsed) || $invalid_addresses)
				throw new Exception_DevblocksValidationError("The email address you provided is invalid.");
			
			// Only the normalized address is checked, stored, and mailed
			$register_email = DevblocksPlatform::strLower(reset($addresses_parsed)['email']);
			
			// It must still be the same single address when parsed again (e.g. by the mailer)
			if([$register_email] !== array_column(CerberusMail::parseRfcAddresses($register_email) ?: [], 'email'))
				throw new Exception_DevblocksValidationError("The email address you provided is invalid.");
			
			// Check to see if the address is currently assigned to an account
			if(null != ($address = DAO_Address::lookupAddress($register_email, false)) && !empty($address->contact_id))
				throw new Exception_DevblocksValidationError("The provided email address is already associated with an account.");
				
			// The address found must be exactly the one being registered
			if($address instanceof Model_Address && ($address->is_banned || DevblocksPlatform::strLower($address->email) !== $register_email))
				throw new Exception_DevblocksValidationError("The provided email address is not available.");
			
			// If there's already a confirmation code in the past (t) mins
			$past_confirmation = DAO_ConfirmationCode::getByMeta('support_center.login.register.verify', [
				'email' => $register_email,
			]);
			
			if($past_confirmation) {
				if(!$past_confirmation->isExpired())
					throw new Exception_DevblocksValidationError("This email address is already pending registration. Please try again later.");
				
				// Retire the dead code so it can't shadow the one we're about to send
				DAO_ConfirmationCode::delete($past_confirmation->id);
			}
			
			// Send a confirmation code
			$fields = array(
				DAO_ConfirmationCode::CONFIRMATION_CODE => CerberusApplication::generatePassword(8),
				DAO_ConfirmationCode::NAMESPACE_KEY => 'support_center.login.register.verify',
				DAO_ConfirmationCode::META_JSON => json_encode(array(
					'email' => $register_email,
				)),
				DAO_ConfirmationCode::CREATED => time(),
			);
			DAO_ConfirmationCode::create($fields);

			// Quick send
			$msg = sprintf(
				"Your confirmation code: %s",
				urlencode($fields[DAO_ConfirmationCode::CONFIRMATION_CODE])
			);
			CerberusMail::quickSend($register_email,"Please confirm your email address", $msg, is_sensitive: true);
			
			// Update the preferred email address
			$tpl->assign('email', $register_email);
			
		} catch(Exception_DevblocksValidationError $e) {
			$tpl->assign('error', $e->getMessage());
			DevblocksPlatform::setHttpResponse(new DevblocksHttpResponse(array('portal',ChPortalHelper::getCode(),'login','register')));
			return;
			
		} catch(Throwable) {
			$tpl->assign('error', 'An unexpected error occurred.');
			DevblocksPlatform::setHttpResponse(new DevblocksHttpResponse(array('portal',ChPortalHelper::getCode(),'login','register')));
			return;
			
		}
		
		DevblocksPlatform::setHttpResponse(new DevblocksHttpResponse(array('portal',ChPortalHelper::getCode(),'login','register','confirm')));
	}
	
	private function _portalAction_doRegisterConfirm() {
		$tpl = DevblocksPlatform::services()->templateSandbox();
		$url_writer = DevblocksPlatform::services()->url();
		$umsession = ChPortalHelper::getSession();
		
		if('POST' != DevblocksPlatform::getHttpMethod())
			DevblocksPlatform::dieWithHttpError(null, 405);
		
		if(DAO_CommunityToolProperty::get(ChPortalHelper::getCode(), 'auth.register.disabled', 0))
			DevblocksPlatform::dieWithHttpError(null, 404);
		
		$email = DevblocksPlatform::importGPC($_POST['email'] ?? null, 'string','');
		$confirm = DevblocksPlatform::importGPC($_POST['confirm'] ?? null, 'string','');
		$first_name = DevblocksPlatform::importGPC($_POST['first_name'] ?? null, 'string','');
		$last_name = DevblocksPlatform::importGPC($_POST['last_name'] ?? null, 'string','');
		$password = DevblocksPlatform::importGPC($_POST['password'] ?? null, 'string','');
		$password2 = DevblocksPlatform::importGPC($_POST['password2'] ?? null, 'string','');
		
		try {
			// We need the basics in place
			if(empty($email)) {
				DevblocksPlatform::redirectURL($url_writer->write('c=login', true));
			}
			
			// Lookup the code by address, not by what was typed, so a wrong guess counts against it
			$code = DAO_ConfirmationCode::getByMeta('support_center.login.register.verify', [
				'email' => DevblocksPlatform::strLower($email),
			]);
			
			if(!$code)
				throw new Exception_DevblocksValidationError("Your confirmation code is invalid.");
			
			if($code->isExpired())
				throw new Exception_DevblocksValidationError("Your confirmation code has expired. Please request a new one.");
			
			// The code stands until it expires, so the lock has to gate redemption; deleting it here
			// would clear the pending-request throttle and hand out a fresh code on demand
			if($code->failed_attempts >= DAO_ConfirmationCode::MAX_FAILED_ATTEMPTS)
				throw new Exception_DevblocksValidationError("Too many incorrect attempts. Please wait a few minutes and request a new confirmation code.");
			
			// Compare code
			if(!hash_equals($code->confirmation_code, DevblocksPlatform::strUpper(trim($confirm)))) {
				DAO_ConfirmationCode::recordFailedAttempt($code->id);
				throw new Exception_DevblocksValidationError("Your confirmation code is invalid.");
			}

			// Password
			if(empty($password) || empty($password2))
				throw new Exception_DevblocksValidationError("Your password cannot be blank.");

			if(0 != strcmp($password, $password2))
				throw new Exception_DevblocksValidationError("Your passwords do not match.");
			
			if(strlen($password) < 8)
				throw new Exception_DevblocksValidationError("Your password must be at least 8 characters.");
				
			// Load the address the code was sent to
			$register_email = DevblocksPlatform::strLower($code->meta['email'] ?? '');
			
			if(!$register_email || !($address = DAO_Address::lookupAddress($register_email, true)))
				throw new Exception_DevblocksValidationError("You have provided an invalid email address.");
			
			// The resolved address must be exactly the one the code was sent to
			if(DevblocksPlatform::strLower($address->email) !== $register_email)
				throw new Exception_DevblocksValidationError("You have provided an invalid email address.");
			
			// The address may have been claimed or banned since the code was sent
			if(!empty($address->contact_id))
				throw new Exception_DevblocksValidationError("The email address you provided is already associated with an account.");
			
			if($address->is_banned)
				throw new Exception_DevblocksValidationError("The email address you provided is not available.");

			// Create the contact
			$fields = array(
				DAO_Contact::PRIMARY_EMAIL_ID => $address->id,
				DAO_Contact::FIRST_NAME => $first_name,
				DAO_Contact::LAST_NAME => $last_name,
				DAO_Contact::LAST_LOGIN_AT => time(),
				DAO_Contact::CREATED_AT => time(),
			) + DAO_Contact::getPasswordFields($password);
			$contact_id = DAO_Contact::create($fields);
			
			if(empty($contact_id) || null == ($contact = DAO_Contact::get($contact_id)))
				throw new Exception_DevblocksValidationError("There was an error creating your account.");
				
			// Link email
			DAO_Address::update($address->id,array(
				DAO_Address::CONTACT_ID => $contact_id,
			));
			
			// Delete confirmation and one-time login token
			DAO_ConfirmationCode::delete($code->id);
			
			// Log in the session
			
			$umsession->login($contact);
			
			// Bot events
			
			if(DevblocksPlatform::isPluginEnabled('cerb.behaviors.legacy')) {
				Event_ContactRegisteredInSupportCenter::trigger($contact_id, null);
			}
			
			// Redirect
			
			$address_uri = urlencode(str_replace(array('@','.'),array('_at_','_dot_'),$address->email));
			DevblocksPlatform::redirectURL($url_writer->write('c=account&a=email&address='.$address_uri, true));
			
		} catch(Exception_DevblocksValidationError $e) {
			$tpl->assign('error', $e->getMessage());
			
		} catch(Throwable) {
			$tpl->assign('error', 'An unexpected error occurred.');
		}
		
		DevblocksPlatform::setHttpResponse(new DevblocksHttpResponse(array('portal',ChPortalHelper::getCode(),'login','register','confirm')));
	}
	
	private function _portalAction_doRecover() {
		$tpl = DevblocksPlatform::services()->templateSandbox();
		$umsession = ChPortalHelper::getSession();
		
		if('POST' != DevblocksPlatform::getHttpMethod())
			DevblocksPlatform::dieWithHttpError(null, 405);
		
		if(DAO_CommunityToolProperty::get(ChPortalHelper::getCode(), 'auth.recover.disabled', 0))
			DevblocksPlatform::dieWithHttpError(null, 404);
		
		$email = DevblocksPlatform::importGPC($_POST['email'] ?? null, 'string','');
		$given_captcha = DevblocksPlatform::importGPC($_REQUEST['captcha'] ?? null,'string','');
		$stored_captcha = $umsession->getProperty(UmScApp::SESSION_CAPTCHA, '');
		
		// Clear the CAPTCHA after comparison
		$umsession->setProperty(UmScApp::SESSION_CAPTCHA, null);
		
		try {
			// Check CAPTCHA first, so account lookups below can't be repeated without solving it
			if(!$stored_captcha || !$given_captcha || 0 != strcasecmp($stored_captcha, $given_captcha))
				throw new Exception_DevblocksValidationError("Your text did not match the image.");
			
			// Verify email is a contact
			if(null == ($address = DAO_Address::lookupAddress($email, false)))
				throw new Exception_DevblocksValidationError("The email address you provided is not registered.");
			
			if($address->is_banned)
				throw new Exception_DevblocksValidationError("This account is locked.");
			
			if(!$address->contact_id || null == ($contact = DAO_Contact::get($address->contact_id)))
				throw new Exception_DevblocksValidationError("The email address you provided is not registered.");
			
			// If there's already a confirmation code in the past (t) mins
			$past_reset = DAO_ConfirmationCode::getByMeta('support_center.login.recover', [
				'contact_id' => intval($address->contact_id),
				'address_id' => intval($address->id),
			]);
			
			if($past_reset) {
				if(!$past_reset->isExpired())
					throw new Exception_DevblocksValidationError("This email address is already pending recovery. Please try again later.");
				
				// Retire the dead code so it can't shadow the one we're about to send
				DAO_ConfirmationCode::delete($past_reset->id);
			}
			
			// Generate + send confirmation
			$fields = array(
				DAO_ConfirmationCode::CONFIRMATION_CODE => CerberusApplication::generatePassword(8),
				DAO_ConfirmationCode::NAMESPACE_KEY => 'support_center.login.recover',
				DAO_ConfirmationCode::META_JSON => json_encode(array(
					'contact_id' => intval($contact->id),
					'address_id' => intval($address->id),
				)),
				DAO_ConfirmationCode::CREATED => time(),
			);
			DAO_ConfirmationCode::create($fields);

			// Quick send
			$msg = sprintf(
				"Your confirmation code: %s",
				urlencode($fields[DAO_ConfirmationCode::CONFIRMATION_CODE])
			);
			CerberusMail::quickSend($address->email,"Please confirm your email address", $msg, is_sensitive: true);
			
			$tpl->assign('email', $address->email);
			
		} catch (Exception_DevblocksValidationError $e) {
			$tpl->assign('error', $e->getMessage());
			DevblocksPlatform::setHttpResponse(new DevblocksHttpResponse(array('portal',ChPortalHelper::getCode(),'login','forgot')));
			return;
			
		} catch (Throwable) {
			$tpl->assign('error', 'An unexpected error occurred.');
			DevblocksPlatform::setHttpResponse(new DevblocksHttpResponse(array('portal',ChPortalHelper::getCode(),'login','forgot')));
			return;
		}
		
		DevblocksPlatform::setHttpResponse(new DevblocksHttpResponse(array('portal',ChPortalHelper::getCode(),'login','forgot','confirm')));
	}
	
	private function _portalAction_recoverAccount() {
		$umsession = ChPortalHelper::getSession();
		$url_writer = DevblocksPlatform::services()->url();
		$tpl = DevblocksPlatform::services()->templateSandbox();
		
		if('POST' != DevblocksPlatform::getHttpMethod())
			DevblocksPlatform::dieWithHttpError(null, 405);
		
		if(DAO_CommunityToolProperty::get(ChPortalHelper::getCode(), 'auth.recover.disabled', 0))
			DevblocksPlatform::dieWithHttpError(null, 404);
		
		$email = DevblocksPlatform::importGPC($_POST['email'] ?? null, 'string','');
		$confirm = DevblocksPlatform::importGPC($_POST['confirm'] ?? null, 'string','');
		$password_new = DevblocksPlatform::importGPC($_POST['password_new'] ?? null, 'string','');
		$password_new_confirm = DevblocksPlatform::importGPC($_POST['password_new_confirm'] ?? null, 'string','');
		
		try {
			$tpl->assign('email', $email);
			
			// Verify email is a contact
			if(!$email || !($address = DAO_Address::lookupAddress($email, false)))
				throw new Exception_DevblocksValidationError("Your confirmation code is invalid.");
			
			if(empty($address->contact_id) || null == ($contact = DAO_Contact::get($address->contact_id)))
				throw new Exception_DevblocksValidationError("Your confirmation code is invalid.");
			
			// Lookup the code by contact, not by what was typed, so a wrong guess counts against it
			$code = DAO_ConfirmationCode::getByMeta('support_center.login.recover', [
				'contact_id' => intval($contact->id),
				'address_id' => intval($address->id),
			]);
			
			if(!$code)
				throw new Exception_DevblocksValidationError("Your confirmation code is invalid.");
			
			if($code->isExpired())
				throw new Exception_DevblocksValidationError("Your confirmation code has expired. Please request a new one.");
			
			// The code stands until it expires, so the lock has to gate redemption; deleting it here
			// would clear the pending-request throttle and hand out a fresh code on demand
			if($code->failed_attempts >= DAO_ConfirmationCode::MAX_FAILED_ATTEMPTS)
				throw new Exception_DevblocksValidationError("Too many incorrect attempts. Please wait a few minutes and request a new confirmation code.");
			
			// Compare code
			if(!hash_equals($code->confirmation_code, DevblocksPlatform::strUpper(trim($confirm)))) {
				DAO_ConfirmationCode::recordFailedAttempt($code->id);
				throw new Exception_DevblocksValidationError("Your confirmation code is invalid.");
			}
			
			if(!$password_new || !$password_new_confirm)
				throw new Exception_DevblocksValidationError("A new password is required.");
			
			if(strlen($password_new) < 8)
				throw new Exception_DevblocksValidationError("Your new password must be at least 8 characters.");
			
			if($password_new != $password_new_confirm)
				throw new Exception_DevblocksValidationError("Your confirmed password does not match.");
			
			// Success (delete token and one-time log in token)
			DAO_ConfirmationCode::delete($code->id);
			
			// Set new password
			$fields = DAO_Contact::getPasswordFields($password_new);
			DAO_Contact::update($contact->id, $fields);
			
			// Sign in with the new password
			$contact->auth_password = $fields[DAO_Contact::AUTH_PASSWORD];
			$contact->auth_salt = $fields[DAO_Contact::AUTH_SALT];
			$contact->auth_method = $fields[DAO_Contact::AUTH_METHOD];
			
			// Log in the session
			$umsession->login($contact);
			DevblocksPlatform::redirectURL($url_writer->write('c=account&a=password', true));
			
		} catch (Exception_DevblocksValidationError $e) {
			$tpl->assign('error', $e->getMessage());
			
		} catch (Throwable) {
			$tpl->assign('error', 'An unexpected error occurred.');
		}
		
		DevblocksPlatform::setHttpResponse(new DevblocksHttpResponse(array('portal',ChPortalHelper::getCode(),'login','forgot','confirm')));
	}
	
	/**
	 * pull auth info out of $_POST, check it, return user_id or false
	 *
	 * @return boolean whether login succeeded
	 */
	private function _portalAction_authenticate() {
		$umsession = ChPortalHelper::getSession();
		$tpl = DevblocksPlatform::services()->templateSandbox();
		
		if('POST' != DevblocksPlatform::getHttpMethod())
			DevblocksPlatform::dieWithHttpError(null, 405);
		
		$email = DevblocksPlatform::importGPC($_POST['email'] ?? null);
		$pass = DevblocksPlatform::importGPC($_POST['password'] ?? null);
		
		// Clear the past session
		$umsession->logout();
		
		try {
			// Without a contact password to check, run a dummy bcrypt verify so the response time doesn't
			// show which addresses have an account (the plaintext of this hash was random and discarded)
			if(
				null == ($addy = DAO_Address::lookupAddress($email, FALSE))
				|| empty($addy->contact_id)
				|| null == ($contact = $addy->getContact())
				|| !$contact->auth_password
			) {
				password_verify($pass, '$2y$12$jJTYvxXn40N9M5RxfCTncOZWELvy6.1gu.QqTAygrBOWCofB3HEpq');
				throw new Exception_DevblocksValidationError("Login failed.");
			}
			
			if($addy->is_banned)
				throw new Exception_DevblocksValidationError("Login failed.");
			
			// Compare password
			if(!DAO_Contact::verifyPassword($contact, $pass))
				throw new Exception_DevblocksValidationError("Login failed.");
			
			$umsession->login($contact);
			
			$original_path = $umsession->getProperty('login.original_path', '');
			$path = !empty($original_path) ? explode('/', $original_path) : array();
			
			DevblocksPlatform::redirect(new DevblocksHttpResponse($path));
			
		} catch (Exception_DevblocksValidationError $e) {
			$tpl->assign('error', $e->getMessage());
			
		} catch (Throwable) {
			$tpl->assign('error', 'An unexpected error occurred.');
		}
		
		DevblocksPlatform::setHttpResponse(new DevblocksHttpResponse(array('portal',ChPortalHelper::getCode(),'login')));
	}
};

class UmScAbstractViewLoader {
	static $views = null;
	const VISIT_ABSTRACTVIEWS = 'abstractviews_list';

	static protected function _init() {
		$umsession = ChPortalHelper::getSession();
		self::$views = $umsession->getProperty(self::VISIT_ABSTRACTVIEWS, array());
	}

	/**
	 * @param string $view_label Abstract view identifier
	 * @return boolean
	 */
	static function exists($view_label) {
		if(is_null(self::$views))
			self::_init();
		
		return isset(self::$views[$view_label]);
	}

	/**
	 *
	 * @param string $class UmScAbstractView
	 * @param string $view_label ID
	 * @return C4_AbstractView instance
	 */
	static function getView($class, $view_label) {
		if(is_null(self::$views)) {
			self::_init();
		}

		if(!self::exists($view_label)) {
			if(empty($class) || !class_exists($class))
				return null;
				
			$view = new $class;
			self::setView($view_label, $view);
			return $view;
		}

		$model = self::$views[$view_label];
		$view = self::unserializeAbstractView($model);

		return $view;
	}

	/**
	 *
	 * @param string $class UmScAbstractView
	 * @param string $view_label ID
	 * @param C4_AbstractView $view
	 */
	static function setView($view_label, $view) {
		if(is_null(self::$views)) self::_init();
		self::$views[$view_label] = self::serializeAbstractView($view);
		self::_save();
	}

	static function deleteView($view_label) {
		unset(self::$views[$view_label]);
		self::_save();
	}
	
	static protected function _save() {
		// persist
		$umsession = ChPortalHelper::getSession();
		$umsession->setProperty(self::VISIT_ABSTRACTVIEWS, self::$views);
	}

	static function serializeAbstractView($view) {
		if(!($view instanceof C4_AbstractView))
			return null;
		
		return [
			'class_name' => get_class($view),
			'id' => $view->id,
			'name' => $view->name,
			
			'view_columns' => $view->view_columns,
			'columnsHidden' => $view->getColumnsHidden(),
			
			'paramsEditable' => json_encode($view->getEditableParams()),
			'paramsDefault' => json_encode($view->getParamsDefault()),
			'paramsRequired' => json_encode($view->getParamsRequired()),
			
			'renderPage' => $view->renderPage,
			'renderLimit' => $view->renderLimit,
			
			'renderSort' => $view->getSorts(),
		];
	}

	static function unserializeAbstractView(array $model) : ?C4_AbstractView {
		if(!class_exists($model['class_name'] ?? ''))
			return null;
		
		if(!in_array($model['class_name'], [
			'UmSc_KbArticleView',
			'UmSc_TicketHistoryView',
		]))
			return null;
		
		if(!is_a($model['class_name'], 'C4_AbstractView', true))
			return null;
		
		if(null == ($inst = new $model['class_name']))
			return null;

		/* @var $inst C4_AbstractView */
			
		$inst->id = $model['id'] ?? '';
		$inst->name = $model['name'] ?? '';
		
		$inst->view_columns = $model['view_columns'] ?? [];
		$inst->addColumnsHidden($model['columnsHidden'] ?? [], true);
		
		$inst->addParams(DAO_WorkerViewModel::decodeParamsJson($model['paramsEditable'] ?? ''));
		$inst->addParamsDefault(DAO_WorkerViewModel::decodeParamsJson($model['paramsDefault'] ?? ''));
		$inst->addParamsRequired(DAO_WorkerViewModel::decodeParamsJson($model['paramsRequired'] ?? ''));

		$inst->renderPage = (int)$model['renderPage'];
		$inst->renderLimit = (int)$model['renderLimit'];
		
		if(is_array($model['renderSort'] ?? null)) {
			if(1 == count($model['renderSort'])) {
				$inst->renderSortBy = key($model['renderSort']);
				$inst->renderSortAsc = current($model['renderSort']);
				
			} else {
				$inst->renderSortBy = array_keys($model['renderSort']);
				$inst->renderSortAsc = array_values($model['renderSort']);
			}
		}

		return $inst;
	}
};

class UmScCssController extends Extension_UmScController {
	function __construct($manifest=null) {
		parent::__construct($manifest);
	}
	
	public function isVisible() {
		return true;
	}
	
	public function invoke(string $action, ?DevblocksHttpRequest $request=null) {
		return false;
	}
	
	function handleRequest(DevblocksHttpRequest $request) {
		$user_stylesheet = DAO_CommunityToolProperty::get(ChPortalHelper::getCode(), UmScApp::PARAM_USER_STYLESHEET, '');
		
		DevblocksPlatform::services()->http()
			->setHeader('Cache-Control', 'max-age=86400') // 1 day // , must-revalidate
			->setHeader('Content-Type', 'text/css')
			->setHeader('Expires', gmdate('D, d M Y H:i:s', time()+86400) . ' GMT') // 1 day
		;
		
		echo $user_stylesheet;
		DevblocksPlatform::exit();
	}
}

class UmScRssController extends Extension_UmScController {
	public function isVisible() {
		return false;
	}
	
	function invoke(string $action, ?DevblocksHttpRequest $request=null) {
		return false;
	}
	
	function handleRequest(DevblocksHttpRequest $request) {
		@$path = $request->path;
				
		if(empty($path) || !is_array($path))
			return;

		$uri = array_shift($path);
		
		$rss_controllers = DevblocksPlatform::getExtensions('usermeet.sc.rss.controller');
		
		foreach($rss_controllers as $extension_id => $rss_controller) {
			if(0==strcasecmp($rss_controller->params['uri'],$uri)) {
				$controller = DevblocksPlatform::getExtension($extension_id, true);
				$controller->handleRequest(new DevblocksHttpRequest($path));
				return;
			}
		}
		
		// [TODO] sub-controller not found
	}
};
