<?php
namespace Cerb\AutomationBuilder\Action;

use CerberusContexts;
use DAO_Attachment;
use DAO_AutomationResource;
use DAO_ConnectedAccount;
use DevblocksDictionaryDelegate;
use DevblocksPlatform;
use Exception_DevblocksAutomationError;
use GuzzleHttp\Psr7\Request;
use GuzzleHttp\Psr7\Utils;
use Model_Automation;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\UriInterface;

class HttpRequestAction extends AbstractAction {
	/**
	 * (Security) Reduce every URL in an error message to its scheme and host. After a connected
	 * account signs a request, its URL may hold a credential in the query string or path.
	 */
	static function redactErrorUrls(?string $error) : string {
		return preg_replace_callback(
			'#\b([a-z][a-z0-9+.\-]*)://[^\s\'"<>]+#i',
			function($match) {
				$parts = parse_url($match[0]);
				
				if(!is_array($parts) || !($parts['host'] ?? null))
					return $match[1] . '://[redacted]';
				
				return sprintf('%s://%s%s',
					DevblocksPlatform::strLower($parts['scheme'] ?? $match[1]),
					$parts['host'],
					($parts['port'] ?? null) ? (':' . intval($parts['port'])) : ''
				);
			},
			strval($error)
		) ?? '';
	}
	
	const ID = 'http.request';
	
	function activate(Model_Automation $automation, DevblocksDictionaryDelegate $dict, array &$node_memory, ?string &$error=null) : string|false {
		$http = DevblocksPlatform::services()->http();
		$validation = DevblocksPlatform::services()->validation();
		
		// [TODO] SSL certs
		// [TODO] User-level option to follow redirects
		
		$num_attempts = 0;
		
		do {
			$error = null;
			$should_retry = false;
			$num_attempts++;
			
			$params = $automation->getParams($this->node, $dict);
			$policy = $automation->getPolicy();
			
			$inputs = $params['inputs'] ?? [];
			$output = $params['output'] ?? null;
			
			try {
				$validation->reset();
				
				// Params validation
				
				$validation->addField('inputs', 'inputs:')
					->array();
				
				$validation->addField('output', 'output:')
					->string()
					->setRequired(true);
				
				if (false === ($validation->validateAll($params, $error)))
					throw new Exception_DevblocksAutomationError($error);
				
				$validation->reset();
				
				// Inputs validation
				
				$validation->addField('authentication', 'inputs:authentication:')
					->string();
				
				if (!array_key_exists('method', $inputs))
					$inputs['method'] = 'GET';
				
				$validation->addField('url', 'inputs:url:')
					->url()
					->setMaxLength(2048)
					->setRequired(true);
				
				$validation->addField('method', 'inputs:method:')
					->string()
					->addFormatter($validation->formatters()->stringUpper())
					->setPossibleValues(['GET', 'PUT', 'POST', 'PATCH', 'DELETE', 'OPTIONS', 'HEAD']);
				
				$validation->addField('headers', 'inputs:headers:')
					->stringOrArray()
					->setMaxLength(8192);
				
				$validation->addField('body', 'inputs:body:')
					->stringOrArray()
					->setMaxLength(16_777_216);
				
				$validation->addField('timeout', 'inputs:timeout:')
					->float()
					->setMin(0)
					->setMax(60);
				
				$validation->addField('response', 'inputs:response:')
					->array();
				
				if (false === ($validation->validateAll($inputs, $error)))
					throw new Exception_DevblocksAutomationError($error);
				
				$action_dict = DevblocksDictionaryDelegate::instance([
					'node' => [
						'id' => $this->node->getId(),
						'type' => self::ID,
					],
					'inputs' => $inputs,
					'output' => $output,
				]);
				
				if (!$policy->isCommandAllowed(self::ID, $action_dict)) {
					$error = sprintf(
						"The automation policy does not allow this command (%s).",
						self::ID
					);
					throw new Exception_DevblocksAutomationError($error);
				}
				
				$headers = [];
				$url = $inputs['url'] ?? null;
				$method = $inputs['method'] ?? null;
				$body = $inputs['body'] ?? null;
				
				if (array_key_exists('headers', $inputs)) {
					if (is_string($inputs['headers'])) {
						$headers = \GuzzleHttp\Utils::headersFromLines(DevblocksPlatform::parseCrlfString($inputs['headers']));
						
						$headers = array_combine(
							array_map(fn($k) => DevblocksPlatform::strLower($k), array_keys($headers)),
							array_map(fn($v) => current($v), $headers)
						);
						
					} else if (is_array($inputs['headers'])) {
						$headers = array_combine(
							array_map(fn($k) => DevblocksPlatform::strLower($k), array_keys($inputs['headers'])),
							$inputs['headers']
						);
					}
				}
				
				if (is_string($body) && array_key_exists('content-type', $headers) && 'application/vnd.cerb.uri' == $headers['content-type']) {
					if (!($uri_parts = DevblocksPlatform::services()->ui()->parseURI($body)))
						throw new Exception_DevblocksAutomationError('Failed to parse the `cerb:` URI body');
					
					if (CerberusContexts::isSameContext(CerberusContexts::CONTEXT_AUTOMATION_RESOURCE, $uri_parts['context'])) {
						if (!($resource = DAO_AutomationResource::get($uri_parts['context_id'])))
							throw new Exception_DevblocksAutomationError("Failed to load automation resource id #" . $uri_parts['context_id']);
						
						$headers['content-type'] = $resource->mime_type;
						
						$fp = DevblocksPlatform::getTempFile();
						
						if (!($resource->getFileContents($fp)))
							throw new Exception_DevblocksAutomationError("Failed to load content for automation resource id #" . $uri_parts['context_id']);
						
						$body = Utils::streamFor($fp);
						
					} else if (CerberusContexts::isSameContext(CerberusContexts::CONTEXT_ATTACHMENT, $uri_parts['context'])) {
						if (!($attachment = DAO_Attachment::get($uri_parts['context_id'])))
							throw new Exception_DevblocksAutomationError("Failed to load attachment id #" . $uri_parts['context_id']);
						
						$headers['content-type'] = $attachment->mime_type;
						
						$fp = DevblocksPlatform::getTempFile();
						
						if (!($attachment->getFileContents($fp)))
							throw new Exception_DevblocksAutomationError("Failed to load content for attachment id #" . $uri_parts['context_id']);
						
						$body = Utils::streamFor($fp);
					}
					
				} else if (is_string($body)) {
					if (!array_key_exists('content-type', $headers))
						$headers['content-type'] = 'application/x-www-form-urlencoded';
					
				} else if (is_array($body)) {
					if (!array_key_exists('content-type', $headers))
						$headers['content-type'] = 'application/x-www-form-urlencoded';
					
					$request_content_type = $headers['content-type'];
					list($request_content_type,) = array_pad(explode(';', $request_content_type, 2), 2, '');
					$request_content_type = trim(DevblocksPlatform::strLower($request_content_type));
					
					switch ($request_content_type) {
						case 'application/json':
						case 'application/x-amz-json-1.0':
						case 'application/x-amz-json-1.1':
							$body = json_encode($body, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
							break;
						
						case 'application/x-yaml':
						case 'text/yaml':
							$body = DevblocksPlatform::services()->string()->yamlEmit($body, false);
							break;
						
						default:
							$body = DevblocksPlatform::services()->url()->arrayToQueryString($body);
							break;
					}
				}
				
				$request = new Request($method, $url, $headers, $body);

				$request_options = [
					'http_errors' => false,
					'allow_redirects' => [
						// The policy only saw `inputs:url:`, so each redirect target must be allowed by it too
						'on_redirect' => function(RequestInterface $request, ResponseInterface $response, UriInterface $redirect_uri) use ($policy, $inputs, $output) {
							$redirect_dict = DevblocksDictionaryDelegate::instance([
								'node' => [
									'id' => $this->node->getId(),
									'type' => self::ID,
								],
								'inputs' => array_merge($inputs, ['url' => strval($redirect_uri)]),
								'output' => $output,
							]);

							if(!$policy->isCommandAllowed(self::ID, $redirect_dict)) {
								throw new Exception_DevblocksAutomationError(sprintf(
									"The automation policy does not allow this command (%s) to follow a redirect to %s",
									self::ID,
									self::redactErrorUrls(strval($redirect_uri))
								));
							}
						},
					],
					'timeout' => 25,
				];

				/*
				if(isset($options['ignore_ssl_validation']) && $options['ignore_ssl_validation']) {
					$request_options['verify'] = false;
				}
				*/
				
				if (array_key_exists('timeout', $inputs) && $inputs['timeout']) {
					$request_options['timeout'] = $inputs['timeout'];
				}
				
				if (array_key_exists('authentication', $inputs) && $inputs['authentication']) {
					$uri_parts = DevblocksPlatform::services()->ui()->parseURI($inputs['authentication']);
					
					if (is_numeric($uri_parts['context_id'])) {
						$connected_account = DAO_ConnectedAccount::get($uri_parts['context_id']);
					} else {
						$connected_account = DAO_ConnectedAccount::getByUri($uri_parts['context_id']);
					}
					
					if (!$connected_account) {
						$error = sprintf('Unknown account for authentication (%s)',
							$inputs['authentication']
						);
						return false;
					}
					
					if (!$connected_account->authenticateHttpRequest($request, $request_options, [CerberusContexts::CONTEXT_APPLICATION, 0])) {
						$error = sprintf('Failed to authenticate with account (%s)',
							$inputs['authentication']
						);
						return false;
					}
				}
				
				$error = null;
				$error_response = null;
				
				$response = $http->sendRequest($request, $request_options, $error, $error_response);
				
				if (false === $response) {
					$error = self::redactErrorUrls($error);
					
					if (null != ($event_error = $this->node->getChildBySuffix(':on_error'))) {
						$error_dict = [];
						
						if ($error_response instanceof ResponseInterface) {
							if (false === ($error_dict = $this->_buildResults($error_response, $inputs, $error)))
								return false;
						}
						
						$error_dict['url'] = $url;
						$error_dict['error'] = $error;
						
						if ($output) {
							$dict->set($output, $error_dict);
						}
						
						return $event_error->getId();
						
					} else {
						return false;
					}
					
				} else {
					// If we received an unauthenticated response, try refreshing the token once
					if(
						401 == $response->getStatusCode()
						&& 1 == $num_attempts
						&& isset($connected_account)
						&& ($service_ext = $connected_account->getServiceExtension())
						&& $service_ext->id == \ServiceProvider_OAuth2::ID
					) {
						// If the connected account supports refreshing auth, try once
						/* @var $service_ext \ServiceProvider_OAuth2 */
						if(($service_ext->oauthRefresh($connected_account))) {
							$should_retry = true;
							continue;
						}
					}
					
					if ($output) {
						if (false === ($results = $this->_buildResults($response, $inputs, $error)))
							return false;
						
						$results['url'] = $url;
						
						$dict->set($output, $results);
					}
				}
			
			} catch (Exception_DevblocksAutomationError $e) {
				$error = sprintf("[%s] %s", $this->node->getId(), $e->getMessage());
				
				if (null != ($event_error = $this->node->getChildBySuffix(':on_error'))) {
					if ($output) {
						$dict->set($output, [
							'error' => $error,
						]);
					}
					
					return $event_error->getId();
				}
				
				return false;
			}
			
			if (null != ($event_success = $this->node->getChildBySuffix(':on_success'))) {
				return $event_success->getId();
			}
			
		} while($should_retry);
		
		return $this->node->getParent()->getId();
	}
	
	private function _buildResults(ResponseInterface $response, array $inputs, &$error=null) {
		$results = [
			'status_code' => $response->getStatusCode(),
		];
		
		$content_type = $response->getHeaderLine('Content-Type');
		list($content_type, $content_attributes) = array_pad(explode(';', $content_type, 2), 2, '');
		
		$content_type = trim(DevblocksPlatform::strLower($content_type));
		$content_attributes = DevblocksPlatform::parseHttpHeaderAttributes($content_attributes);
		
		$response_headers = [];
		foreach($response->getHeaders() as $k => $v) {
			$response_headers[DevblocksPlatform::strLower($k)] = implode(', ', $v);
		}
		
		$response_size = $response->getBody()->getSize() ?? 0;
		
		// If larger than 1MB, or requested, stream to an automation resource
		if($response_size > 1_024_000 || (array_key_exists('resource', $inputs['response'] ?? []))) {
			$resource_token = DevblocksPlatform::services()->string()->uuid();
			$resource_expires = $inputs['response']['resource']['expires'] ?? (time() + 900); // +15 mins default
			
			$resource_id = DAO_AutomationResource::create([
				DAO_AutomationResource::EXPIRES_AT => $resource_expires,
				DAO_AutomationResource::TOKEN => $resource_token,
				DAO_AutomationResource::MIME_TYPE => $content_type,
			]);
			
			if(!$resource_id) {
				$error = 'Failed to create automation resource';
				return false;
			}
			
			$fp = DevblocksPlatform::getTempFile();
			
			while(!$response->getBody()->eof()) {
				$buffer = $response->getBody()->read(512_000);
				fwrite($fp, $buffer);
			}
			
			$response->getBody()->close();
			
			\Storage_AutomationResource::put($resource_id, $fp);
			
			$results['is_cerb_uri'] = true;
			$results['content_type_original'] = $content_type;
			$results['resource_expires'] = $resource_expires;
			$content_type = 'application/vnd.cerb.uri';
			$response_body = sprintf("cerb:automation_resource:%s", $resource_token);
			
		} else {
			$response_body = $response->getBody()->getContents();
			
			// Fix bad encodings
			if(isset($content_attributes['charset'])) {
				@$response_body = mb_convert_encoding($response_body, $content_attributes['charset']);
			}
			
			// If binary, base64 encode
			if(!DevblocksPlatform::services()->string()->isPrintable($response_body)) {
				$results['is_data_uri'] = true;
				
				$response_body = sprintf('data:%s;base64,%s',
					$content_type,
					base64_encode($response_body)
				);
			}
		}
		
		$results['content_type'] = $content_type;
		$results['headers'] = $response_headers;
		$results['body'] = $response_body;
		
		return $results;
	}
}