<?php
use GuzzleHttp\Psr7\ServerRequest;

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

class Plugin_RestAPI {
	public static function render($array, $format='json') {
		if(!is_array($array))
			return false;

		if('json' == $format) {
			// Fix numeric keys
			if(isset($array['results'])) {
				$filtered_results = array();

				foreach($array['results'] as $v) {
					$filtered_results[] = $v;
				}

				$array['results'] = $filtered_results;
			}

			DevblocksPlatform::services()->http()->setHeader('Content-Type', 'application/json; charset=utf-8');
			echo json_encode($array, JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);

		} elseif ('xml' == $format) {
			DevblocksPlatform::services()->http()->setHeader('Content-Type', 'text/xml; charset=utf-8');
			$xml = new SimpleXMLElement("<response/>");
			self::xml_encode($array, $xml);
			echo $xml->asXML();

		} else {
			DevblocksPlatform::services()->http()->setHeader('Content-Type', 'text/plain; charset=utf-8');
			echo sprintf("'%s' is not implemented.", DevblocksPlatform::strEscapeHtml($format));
		}

		// Prevent sessions from persisting in the API
		session_abort();
		exit;
	}

	private static function xml_encode($object, &$xml) {
		if(is_array($object))
		foreach($object as $k => $v) {
			if(is_array($v)) {
				$e = $xml->addChild("array", '');
				$e->addAttribute("key", $k);
				self::xml_encode($v, $e);

			} else {
				$e = $xml->addChild("string", DevblocksPlatform::strEscapeHtml($v));
				$e->addAttribute("key", (string)$k);
			}
		}
	}
};

class Ch_RestFrontController implements DevblocksHttpRequestHandler {
	protected $_payload = '';

	private function _getRestControllers() {
		$manifests = DevblocksPlatform::getExtensions('cerberusweb.rest.controller', false);
		$controllers = array();

		if(is_array($manifests))
		foreach($manifests as $manifest) {
			if(isset($manifest->params['uri']))
			$controllers[$manifest->params['uri']] = $manifest;
		}

		return $controllers;
	}
	
	private function _getAuthorizedWorkerByLegacySignature(DevblocksHttpRequest $request, &$error=null) {
		$verb = $_SERVER['REQUEST_METHOD'] ?? null;
		$header_date = $_SERVER['HTTP_X_DATE'] ?? null;
		
		// If the custom X-Date: header isn't provided, fall back to Date:
		if(empty($header_date))
			$header_date = $_SERVER['HTTP_DATE'] ?? null;

		@$header_signature = null;

		// Try new header first
		if(isset($_SERVER['HTTP_CERB_AUTH'])) {
			$header_signature = $_SERVER['HTTP_CERB_AUTH'];
		// Fallback to older header
		} elseif(isset($_SERVER['HTTP_CERB5_AUTH'])) {
			$header_signature = $_SERVER['HTTP_CERB5_AUTH'];
		}

		list($auth_access_key, $auth_signature) = array_pad(explode(":", $header_signature, 2), 2, null);
		$url_parts = parse_url(DevblocksPlatform::getWebPath());
		$url_path = $url_parts['path'];
		$url_query = $this->_sortQueryString(@$_SERVER['QUERY_STRING']);
		$string_to_sign_prefix = "$verb\n$header_date\n$url_path\n$url_query\n$this->_payload";

		if(!$this->_validateRfcDate($header_date)) {
			http_response_code(401);
			Plugin_RestAPI::render(array('__status'=>'error', 'message'=>"Access denied! (Invalid timestamp)"));
		}

		// Worker-level auth
		if(null == ($credential = DAO_WebApiCredentials::getByAccessKey($auth_access_key))) {
			http_response_code(401);
			Plugin_RestAPI::render(array('__status'=>'error', 'message'=>"Access denied! (Invalid credentials: access key)"));
		}

		if(null == (@$worker = DAO_Worker::get($credential->worker_id))) {
			http_response_code(401);
			Plugin_RestAPI::render(array('__status'=>'error', 'message'=>"Access denied! (Invalid credentials: worker)"));
		}
		
		if($worker->is_disabled) {
			http_response_code(401);
			Plugin_RestAPI::render(array('__status'=>'error', 'message'=>"Access denied! (Invalid credentials: worker account is disabled)"));
		}

		$secret = DevblocksPlatform::strLower(md5($credential->secret_key));
		$string_to_sign = "$string_to_sign_prefix\n$secret\n";
		$compare_hash = md5($string_to_sign);

		if(!hash_equals($compare_hash, (string) $auth_signature)) {
			http_response_code(401);
			Plugin_RestAPI::render(array('__status'=>'error', 'message'=>"Access denied! (Invalid credentials: checksum)"));
		}

		// REST extensions
		$stack = $request->path;
		@array_shift($stack); // rest

		// Check this API key's path restrictions
		$requested_path = implode('/', $stack);
		$allowed_paths = $credential->params['allowed_paths'] ?? null;

		if(empty($allowed_paths)) {
			http_response_code(401);
			Plugin_RestAPI::render(array('__status'=>'error', 'message'=>"Access denied! (This path is prohibited)"));
		}
		
		$permitted = false;
		
		foreach($allowed_paths as $allowed_path) {
			$pattern = self::allowedPathToRegExp(strval($allowed_path));
			if(preg_match($pattern, $requested_path)) {
				$permitted = true;
				break;
			}
		}

		if(!$permitted) {
			http_response_code(401);
			Plugin_RestAPI::render(array('__status'=>'error', 'message'=>"Access denied! (You are not authorized to make this request)"));
		}
		
		return $worker;
	}
	
	/**
	 * (Security) An API key's allowed path as a regular expression. A `*` at the end matches the rest of
	 * the path; any other `*` only matches within one path segment (e.g. a record type in a search path).
	 */
	static function allowedPathToRegExp(string $allowed_path) : string {
		$is_trailing_wildcard = str_ends_with($allowed_path, '*');
		
		if($is_trailing_wildcard)
			$allowed_path = substr($allowed_path, 0, -1);
		
		$pattern = str_replace('\\*', '[^/]*', preg_quote($allowed_path, '#'));
		
		return '#^' . $pattern . ($is_trailing_wildcard ? '.*' : '') . '$#i';
	}
	
	private function _getAuthorizedWorkerByOAuth2Token(DevblocksHttpRequest $request, &$error=null) {
		$accessTokenRepository = new Cerb_OAuth2AccessTokenRepository();
		
		$publicKey = DevblocksPlatform::services()->oauth()->getServerPublicKey();
		
		// Setup the authorization server
		$server = new \League\OAuth2\Server\ResourceServer(
			$accessTokenRepository,
			$publicKey
		);
		
		$http_request = ServerRequest::fromGlobals();
		
		try {
			new \League\OAuth2\Server\Middleware\ResourceServerMiddleware($server);
			$http_request = $server->validateAuthenticatedRequest($http_request);
			
			// Verify the client ID
			
			$oauth_client_id = $http_request->getAttribute('oauth_client_id');
			
			if(false == ($oauth_app = DAO_OAuthApp::getByClientId($oauth_client_id)))
				throw new Exception_Devblocks("Invalid OAuth2 client.");
			
			// The signed claims must match the worker and app this token was issued to
			
			$oauth_token = DAO_OAuthToken::getAccessToken($http_request->getAttribute('oauth_access_token_id'));
			
			if(
				!$oauth_token
				|| $oauth_token->app_id != $oauth_app->id
				|| $oauth_token->worker_id != $http_request->getAttribute('oauth_user_id')
			)
				throw \League\OAuth2\Server\Exception\OAuthServerException::accessDenied('Access token was issued to a different worker or app');
			
			// Set scopes
			$oauth_scopes = $oauth_app->getScopes($http_request->getAttribute('oauth_scopes'));
			
			$stack = $request->path;
			@array_shift($stack); // rest
			$requested_path = DevblocksPlatform::strTrimEnd(implode('/', $stack), ['.json', '.xml']);
			
			if(!$this->_isHttpRequestAuthorizedForOAuth2Scopes($http_request->getMethod(), $requested_path, $oauth_scopes)) {
				$error = 'Your token does not have permission to use this endpoint.';
				return false;
			}
			
			// Success
			
			$worker_id = $http_request->getAttribute('oauth_user_id');
			
			if(!($worker = DAO_Worker::get($worker_id)))
				return null;
			
			if($worker->is_disabled) {
				http_response_code(401);
				$error = 'Access denied! (Invalid credentials: worker account is disabled)';
				return false;
			}
			
			return $worker;
			
		} catch (\League\OAuth2\Server\Exception\OAuthServerException $e) {
			http_response_code($e->getHttpStatusCode());
			$error = $e->getMessage();
			
		} catch (Exception $e) {
			error_log($e->getMessage());
		}
		
		return null;
	}
	
	private function _isHttpRequestAuthorizedForOAuth2Scopes($requested_method, $requested_path, array $oauth_scopes) {
		$requested_method = DevblocksPlatform::strUpper($requested_method);
		
		foreach($oauth_scopes as $oauth_scope) {
			foreach($oauth_scope['endpoints'] as $data) {
				$methods = ['DELETE', 'GET', 'PATCH', 'POST','PUT'];
				
				$endpoint_pattern = null;
				
				if(is_array($data)) {
					$endpoint_pattern = key($data);
					$endpoint_methods = current($data);
					
					if(!is_array($endpoint_methods))
						$endpoint_methods = [$endpoint_methods];
					
					$endpoint_methods = array_intersect($methods, $endpoint_methods);
					
				} elseif (is_string($data)) {
					$endpoint_pattern = $data;
					$endpoint_methods = $methods;
					
				} else {
					continue;
				}
				
				if(!in_array($requested_method, $endpoint_methods))
					continue;
				
				$endpoint_pattern = self::allowedPathToRegExp(strval($endpoint_pattern));
				
				if(preg_match($endpoint_pattern, $requested_path)) {
					return true;
				}
			}
		}
		
		return false;
	}
	
	private function _getAuthorizedWorker(DevblocksHttpRequest $request, &$error=null) {
		$header_auth = $_SERVER['HTTP_AUTHORIZATION'] ?? null;
		@$header_signature = $_SERVER['HTTP_CERB_AUTH'] ?? $_SERVER['HTTP_CERB5_AUTH'] ?? null;
		
		// Check for OAuth2
		if($header_auth)
			return $this->_getAuthorizedWorkerByOAuth2Token($request, $error);
		
		// Check for legacy signatures
		if($header_signature)
			return $this->_getAuthorizedWorkerByLegacySignature($request, $error);
		
		return null;
	}

	function handleRequest(DevblocksHttpRequest $request) {
		$verb = $_SERVER['REQUEST_METHOD'] ?? null;
		$error = null;
		
		DevblocksPlatform::services()->http()->setHeader('Content-Security-Policy', '');
		
		@$this->_payload = DevblocksPlatform::getHttpBody();
		
		if(!($worker = $this->_getAuthorizedWorker($request, $error))) {
			if(empty($error)) {
				http_response_code(401);
				$error = 'Unauthorized request';
			}
			
			Plugin_RestAPI::render(array('__status'=>'error', 'message' => $error));
		}
		
		// Controller

		$stack = $request->path;
		@array_shift($stack); // rest
		@$controller_uri = array_shift($stack); // e.g. tickets

		$controllers = $this->_getRestControllers();

		if(isset($controllers[$controller_uri])
			&& null != ($controller = DevblocksPlatform::getExtension($controllers[$controller_uri]->id, true))) {
			/* @var $controller Extension_RestController */

			// Set the active worker
			CerberusApplication::setActiveWorker($worker);

			// Set worker language
			DevblocksPlatform::setLocale(!empty($worker->language) ? $worker->language : 'en_US');

			// Set worker timezone
			if(!empty($worker->timezone))
				DevblocksPlatform::setTimezone($worker->timezone);

			// Set worker time format
			$default_time_format = DevblocksPlatform::getPluginSetting('cerberusweb.core', CerberusSettings::TIME_FORMAT, CerberusSettingsDefaults::TIME_FORMAT);
			DevblocksPlatform::setDateTimeFormat(!empty($worker->time_format) ? $worker->time_format : $default_time_format);
			
			// Handle the request
			$controller->setPayload($this->_payload);
			array_unshift($stack, $verb);
			$controller->handleRequest(new DevblocksHttpRequest($stack));

		} else {
			array_unshift($stack, $controller_uri);
			Plugin_RestAPI::render(array('__status'=>'error', 'message'=>"Unknown command (" . implode('/', $stack) . ")"));
		}
	}

	// This maintains the encoding of the caller
	private function _sortQueryString($query) {
		// Strip the leading ?
		$query = ltrim($query, '?');
		
		$args = [];
		
		$parts = explode('&', $query);
		foreach($parts as $part) {
			$pair = explode('=', $part, 2);
			
			if(!is_array($pair))
				continue;
			
			$value = null;
			
			if(2==count($pair)) {
				$value = $part;
			}
			
			if(!isset($args[$pair[0]]))
				$args[$pair[0]] = [];
			
			$args[$pair[0]][] = $part;
		}

		ksort($args);
		
		$results = [];
		
		foreach($args as $values)
			foreach($values as $value)
				$results[] = $value;
		
		return implode("&", $results);
	}

	/**
	 *
	 * @param string $rfcDate
	 * @return boolean
	 */
	private function _validateRfcDate($rfcDate) {
		$diff_allowed = 600; // 10 min
		$mktime_rfcdate = strtotime($rfcDate);
		$mktime_rfcnow = strtotime(date('r'));
		$diff = $mktime_rfcnow - $mktime_rfcdate;
		return ($diff > (-1*$diff_allowed) && $diff < $diff_allowed) ? true : false;
	}

	function writeResponse(DevblocksHttpResponse $response) {
	}
};

abstract class Extension_RestController extends DevblocksExtension {
	const POINT = 'cerberusweb.rest.controller';
	
	const ERRNO_CUSTOM = 'ERROR';
	const ERRNO_ACL = 'ERROR_PERMISSIONS';
	const ERRNO_NOT_IMPLEMENTED = 'ERROR_NOT_IMPLEMENTED';
	const ERRNO_NOT_FOUND = 'ERROR_NOT_FOUND';
	const ERRNO_PARAM_INVALID = 'ERROR_PARAM_INVALID';
	const ERRNO_PARAM_REQUIRED = 'ERROR_PARAM_REQUIRED';
	const ERRNO_SEARCH_FILTERS_INVALID = 'ERROR_SEARCH_FILTERS_INVALID';

	private $_activeWorker = null; /* @var $_activeWorker Model_Worker */
	private $_format = 'json';
	private $_payload = '';

	/**
	 * @internal
	 * 
	 * @param string $message
	 */
	protected function error($code, $message='') {
		// Error codes
		switch($code) {
			case self::ERRNO_ACL:
				if(empty($message))
					$message = 'Access denied.';
				break;

			case self::ERRNO_NOT_IMPLEMENTED:
				if(empty($message))
					$message = 'Not implemented.';
				break;

			case self::ERRNO_NOT_FOUND:
				if(empty($message))
					$message = 'Record not found.';
				break;

			case self::ERRNO_PARAM_INVALID:
				if(empty($message))
					$message = 'Parameter is invalid.';
				break;

			case self::ERRNO_PARAM_REQUIRED:
				if(empty($message))
					$message = 'Required parameter is missing.';
				break;

			case self::ERRNO_SEARCH_FILTERS_INVALID:
				if(empty($message))
					$message = 'The provided search filters are invalid.';
				break;

			default:
			case self::ERRNO_CUSTOM:
				$code = self::ERRNO_CUSTOM;
				if(empty($message))
					$message = '';
				break;
		}

		if(!is_string($message))
			$message = '';

		$out = array(
			'__status' => 'error',
			'__version' => APP_VERSION,
			'__build' => APP_BUILD,
			'__error' => $code,
			'message' => $message,
		);

		return Plugin_RestAPI::render($out, $this->_format);
	}

	/**
	 * @internal
	 */
	private function _expandResults($array, $expand) {
		$dict = new DevblocksDictionaryDelegate($array);

		foreach($expand as $expand_field)
			$dict->$expand_field;

		$values = $dict->getDictionary();

		// If nothing was loaded, don't add the token
		foreach($expand as $expand_field) {
			if(!isset($values[$expand_field]) || is_null($values[$expand_field]))
				unset($values[$expand_field]);
		}

		return $values;
	}

	/**
	 * @internal
	 * 
	 * @param array $array
	 */
	protected function success($array=[]) {
		if(!is_array($array))
			return false;

		$expand = DevblocksPlatform::parseCsvString(DevblocksPlatform::importGPC($_REQUEST['expand'] ?? null,'string',null));
		$show_meta = DevblocksPlatform::importGPC($_REQUEST['show_meta'] ?? null, 'bit',0);

		// [TODO] Bulk load expands (e.g. ticket->org, ticket->sender->org)

		// Do we need to lazy load some fields to be helpful?
		if(is_array($expand) && !empty($expand)) {
			if(isset($array['results'])) {
				foreach(array_keys($array['results']) as $k) {
					if(!isset($array['results'][$k]['_context']))
						continue;

					$array['results'][$k] = $this->_expandResults($array['results'][$k], $expand);
				}

			} else {
				$array = $this->_expandResults($array, $expand);
			}
		}

		// Results meta

		if(isset($array['results']) && is_array($array['results'])) {
			$_labels = null;
			$_types = null;

			// Scrub nested lazy-loaded labels and types
			array_walk($array['results'], function(&$result) use (&$_labels, &$_types) {
				if(null == $_labels && isset($result['_labels']))
					$_labels = $result['_labels'];

				if(null == $_types && isset($result['_types']))
					$_types = $result['_types'];

				unset($result['_labels']);
				unset($result['_types']);

				$scrubs = array('_loaded', '__labels', '__types');

				foreach(array_keys($result) as $k) {
					foreach($scrubs as $scrub)
						if(substr($k, -strlen($scrub)) == $scrub)
							unset($result[$k]);
				}
			});

			// If the client wants to see the meta on resultsets
			if($show_meta) {
				$array['results_meta'] = array();

				if(!empty($_labels))
					$array['results_meta']['labels'] = $_labels;

				if(!empty($_types))
					$array['results_meta']['types'] = $_types;

				if(empty($array['results_meta']))
					unset($array['results_meta']);
			}

		// Scrub lazy-loaded labels and types on a single object
		} else if(is_array($array)) {
			$scrubs = array('_loaded', '__labels', '__types');

			if(!$show_meta) {
				array_push($scrubs, '_labels', '_types');
			}

			foreach(array_keys($array) as $k) {
				foreach($scrubs as $scrub)
					if(substr($k, -strlen($scrub)) == $scrub)
						unset($array[$k]);
			}
		}

		$out = array(
			'__status' => 'success',
			'__version' => APP_VERSION,
			'__build' => APP_BUILD,
		) + $array;

		// Sort by key
		ksort($out);

		return Plugin_RestAPI::render($out, $this->_format);
	}

	/**
	 * @internal
	 */
	public function getPayload() {
		return $this->_payload;
	}

	/**
	 * @internal
	 */
	public function setPayload($payload) {
		$this->_payload = $payload;
	}

	/**
	 * @internal
	 */
	function handleRequest(DevblocksHttpRequest $request) {
		$stack = $request->path;

		// Figure out our format by looking at the last path argument
		$command = explode('.', array_pop($stack));
		$format = array_pop($command);
		$command = implode('.', $command);

		array_push($stack, $command);
		if(null != $format)
			$this->_format = $format;

		// Verb
		@$verb = array_shift($stack);

		switch(DevblocksPlatform::strUpper($verb)) {
			case 'PATCH':
			case 'PUT':
				$_vars = [];
				parse_str($this->getPayload(), $_vars);
				$_POST = array_merge_recursive($_POST, $_vars);
				$_REQUEST = array_merge_recursive($_REQUEST, $_vars);
				break;
		}

		// Verb Actions
		$method = DevblocksPlatform::strLower($verb) .'Action';
		if(method_exists($this,$method)) {
			call_user_func(array(&$this,$method), $stack);
		}
	}

	function getAction($stack) {
		/* Override */
		$this->error(self::ERRNO_NOT_IMPLEMENTED);
	}

	function patchAction($stack) {
		/* Override */
		$this->error(self::ERRNO_NOT_IMPLEMENTED);
	}

	function postAction($stack) {
		/* Override */
		$this->error(self::ERRNO_NOT_IMPLEMENTED);
	}

	function putAction($stack) {
		/* Override */
		$this->error(self::ERRNO_NOT_IMPLEMENTED);
	}

	function deleteAction($stack) {
		/* Override */
		$this->error(self::ERRNO_NOT_IMPLEMENTED);
	}

	/**
	 * @internal
	 */
	protected function _handleSearchBuildParamsCustomFields(&$filters, $context) {
		$params = array();
		// Handle custom fields
		if(is_array($filters))
		foreach($filters as $key => $filter) {

			$parts = explode("_",$filter[0],2);
			if(2==count($parts) && 'custom'==$parts[0] && is_numeric($parts[1])) {
				// Custom Fields
				$fields = DAO_CustomField::getByContext($context);

				if(is_array($fields))
				foreach(array_keys($fields) as $field_id) {
					if($field_id === intval($parts[1])) {
						$field = 'cf_'.$field_id;
						unset($filters[$key]);
					}
				}

				if(!empty($field)) {
					if(!DevblocksSearchCriteria::isValidUntrustedCriteria($filter[1], $filter[2]))
						$this->error(self::ERRNO_SEARCH_FILTERS_INVALID, sprintf("'%s' is not a valid search operator.", is_string($filter[1]) ? $filter[1] : ''));
					
					$params[$field] = new DevblocksSearchCriteria($field, $filter[1], $filter[2]);
				}
			}
		}
		return $params;
	}

	/**
	 * @internal
	 */
	protected function _handleSearchBuildParams($filters) {
		// Criteria
		$params = [];

		if(is_array($filters))
		foreach($filters as $filter) {
			if(!is_array($filter) && 3 != count($filter))
				$this->error(self::ERRNO_SEARCH_FILTERS_INVALID);

			if(!($this instanceof IExtensionRestController) || null === (@$field = $this->translateToken($filter[0], 'search')))
				$this->error(self::ERRNO_SEARCH_FILTERS_INVALID, sprintf("'%s' is not a valid search token.", $filter[0]));

			$oper = $filter[1];
			$value = $filter[2];

			// Translate OPER_IN from JSON arrays to PHP primitives
			switch($oper) {
				case DevblocksSearchCriteria::OPER_IN:
				case DevblocksSearchCriteria::OPER_IN_OR_NULL:
				case DevblocksSearchCriteria::OPER_NIN:
				case DevblocksSearchCriteria::OPER_NIN_OR_NULL:
					if(!is_array($value) && preg_match('#^\[.*\]$#', $value)) {
						$value = json_decode($value, true);

					} elseif(is_array($value)) {
						$value;

					} else {
						$value = array($value);

					}
					break;

				case DevblocksSearchCriteria::OPER_BETWEEN:
					if(!is_array($value) && preg_match('#^\[.*\]$#', $value)) {
						$value = json_decode($value, true);
					}
					break;
			}

			if(!DevblocksSearchCriteria::isValidUntrustedCriteria($oper, $value))
				$this->error(self::ERRNO_SEARCH_FILTERS_INVALID, sprintf("'%s' is not a valid search operator.", is_string($oper) ? $oper : ''));
			
			$params[$field] = new DevblocksSearchCriteria($field, $oper, $value);
		}

		return $params;
	}

	/**
	 * @internal
	 */
	protected function _handlePostSearch($context=null) {
		$query = DevblocksPlatform::importGPC($_REQUEST['q'] ?? null, 'string',null);

		$criteria = DevblocksPlatform::importGPC($_REQUEST['criteria'] ?? null, 'array', []);
		$opers = DevblocksPlatform::importGPC($_REQUEST['oper'] ?? null, 'array', []);
		$values = DevblocksPlatform::importGPC($_REQUEST['value'] ?? null, 'array', []);

		$page = DevblocksPlatform::importGPC($_REQUEST['page'] ?? null, 'integer',1);
		$limit = DevblocksPlatform::importGPC($_REQUEST['limit'] ?? null, 'integer',10);

		$show_results = DevblocksPlatform::importGPC($_REQUEST['show_results'] ?? null, 'string','');
		$show_results = (0 == strlen($show_results) || !empty($show_results)) ? true: false;

		$subtotals = DevblocksPlatform::importGPC($_REQUEST['subtotals'] ?? null, 'array', []);

		$sortToken = DevblocksPlatform::importGPC($_REQUEST['sortBy'] ?? null, 'string',null);
		$sortAsc = DevblocksPlatform::importGPC($_REQUEST['sortAsc'] ?? null, 'integer',1);

		if(count($criteria) != count($opers) || count($criteria) != count($values))
			$this->error(self::ERRNO_SEARCH_FILTERS_INVALID);

		// Filters
		$filters = array();

		if(is_array($criteria))
		foreach($criteria as $idx => $token) {
			$field = $token;
			$oper = $opers[$idx];
			$value = $values[$idx];

			if(!empty($field))
				$filters[$field] = array($field, $oper, $value);
		}

		$options = array(
			'query' => $query,
			'show_results' => $show_results,
			'subtotals' => $subtotals,
		);

		$results = $this->search($filters, $sortToken, $sortAsc, $page, $limit, $options, $context);

		return $results;
	}

	/**
	 * @internal
	 */
	protected function _handleRequiredFields($required, $fields) {
		// Check required fields
		if(is_array($required))
		foreach($required as $reqfield)
			if(!isset($fields[$reqfield]))
				$this->error(self::ERRNO_PARAM_REQUIRED, sprintf("'%s' is a required field.", $reqfield));
	}

	/**
	 * @internal
	 */
	protected function _handleCustomFields($scope_array) {
		$fields = [];

		if(is_array($scope_array))
		foreach(array_keys($scope_array) as $k) {
			$parts = explode("_",$k,2);
			if(2==count($parts) && 'custom'==$parts[0] && is_numeric($parts[1])) {
				$fields[intval($parts[1])] = DevblocksPlatform::importGPC($scope_array[$k]);
			}
		}
		
		// (ACL) File custom fields may only reference files the worker can download
		if(($active_worker = CerberusApplication::getActiveWorker())) {
			foreach($fields as $field_id => $value) {
				if(!($custom_field = DAO_CustomField::get($field_id)))
					continue;
				
				if(!in_array($custom_field->type, [Model_CustomField::TYPE_FILE, Model_CustomField::TYPE_FILES]))
					continue;
				
				$file_ids = [];
				
				foreach((is_array($value) ? $value : explode(',', strval($value))) as $file_id) {
					$file_id = trim(strval($file_id));
					
					// Removing a file doesn't require access to it
					if(str_starts_with($file_id, '-'))
						continue;
					
					if(($file_id = intval(ltrim($file_id, '+'))))
						$file_ids[] = $file_id;
				}
				
				if($file_ids && array_diff($file_ids, Context_Attachment::filterDownloadableByActor($file_ids, $active_worker)))
					$this->error(self::ERRNO_ACL, "You do not have permission to attach one or more of these files.");
			}
		}

		return $fields;
	}

	/**
	 * @internal
	 */
	protected function _handleSearchTokensCustomFields($context) {
		$tokens = [];
		$cfields = DAO_CustomField::getByContext($context, true);

		if(is_array($cfields))
		foreach($cfields as $cfield) {
			switch($cfield->type) {
				case Model_CustomField::TYPE_CHECKBOX:
				case Model_CustomField::TYPE_DROPDOWN:
				case Model_CustomField::TYPE_LIST:
				case Model_CustomField::TYPE_MULTI_CHECKBOX:
				case Model_CustomField::TYPE_NUMBER:
				case Model_CustomField::TYPE_SINGLE_LINE:
				case Model_CustomField::TYPE_WORKER:
					$tokens['custom_' . $cfield->id] = 'cf_' . $cfield->id;
					break;

				default:
					break;
			}
		}

		return $tokens;
	}
	
	/**
	 * @param C4_AbstractView $view
	 * @param string $subtotals
	 * @return array
	 * @internal
	 */
	protected function _handleSearchSubtotals($view, $subtotals) {
		$subtotal_data = [];

		if(is_array($subtotals) && !empty($subtotals)) {
			foreach($subtotals as $subtotal) {
				if(!($this instanceof IExtensionRestController) || null === ($field = $this->translateToken($subtotal, 'subtotal')))
					$this->error(self::ERRNO_SEARCH_FILTERS_INVALID, sprintf("'%s' is not a valid subtotal token.", $subtotal));

				// [TODO] Can we nest this with arbitrary subtotals?  (worker replies -> group)
				$counts = $view->getSubtotalCounts($field);

				$subtotal_data[$subtotal] = [];

				foreach($counts as $key => $count) {
					$data = array(
						'label' => $count['label'],
						'hits' => intval($count['hits']),
					);

					if(0 != strcasecmp($count['label'], $key))
						$data['key'] = $key;

					if(isset($count['children']) && !empty($count['children'])) {
						$data['distribution'] = [];

						foreach($count['children'] as $child_key => $child) {
							$child_data = array(
								'label' => $child['label'],
								'hits' => intval($child['hits']),
							);

							if(0 != strcasecmp($child['label'], $child_key))
								$child_data['key'] = $child_key;

							$data['distribution'][] = $child_data;
						}
					}

					$subtotal_data[$subtotal][] = $data;
				}
			}
		}

		return $subtotal_data;
	}

	/**
	 * @internal
	 */
	protected function _getSearchView($context, $params=array(), $limit=10, $page=0, $sort_by=null, $sort_asc=null) {
		$context_ext = Extension_DevblocksContext::get($context);
		$view_id = DevblocksPlatform::strAlphaNum('api_search_'.$context, '_', '_');

		if(false == ($view = $context_ext->getSearchView($view_id))) /* @var $view C4_AbstractView */
			return false;

		$view->is_ephemeral = true;
		$view->addParams($params, true);
		$view->renderLimit = $limit;
		$view->renderPage = max(0,$page-1);
		$view->renderSortBy = $sort_by;
		$view->renderSortAsc = $sort_asc;
		$view->renderTotal = true;

		if(!empty($sort_by) && !in_array($sort_by, $view->view_columns))
			$view->view_columns[] = $sort_by;

		if(is_array($params))
		foreach(array_keys($params) as $k) {
			if(!in_array($k, $view->view_columns))
				$view->view_columns[] = $k;
		}
		
		// [TODO] Cursors? (ephemeral view id, paging, sort, etc)

		return $view;
	}
};

interface IExtensionRestController {
	function getContext($model);
	function search($filters=array(), $sortToken='', $sortAsc=1, $page=1, $limit=10, $options=array());
	function translateToken($token, $type='dao');
};
