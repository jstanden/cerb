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

class Page_Login extends CerberusPageExtension {
	function isVisible() {
		return true;
	}
	
	public function invoke(string $action) {
		switch($action) {
			case 'signout':
				return $this->_loginAction_signout();
		}
		return false;
	}
	
	static function getErrorMessage($code) {
		$error_messages = [
			'account.disabled' => "Your account is disabled.",
			'account.locked' => "Your account has been temporarily locked after too many failed login attempts. Please wait a few minutes and try again.",
			'auth.expired' => "The code has expired.",
			'auth.failed' => "Authentication failed.",
			'confirm.failed' => "The given confirmation code doesn't match the one on file.",
			'confirm.invalid' => "The given confirmation code is invalid.",
			'consent.changed' => "A newer request replaced the one you were viewing. Please review it before continuing.",
			'email.invalid' => "The provided email address is not valid.",
			'email.unavailable' => "The provided email address is not available.",
			'mfa.failed' => "The security code you entered is incorrect.",
			'password.invalid' => "The given password is invalid.",
			'password.mismatch' => "The given passwords do not match.",
			'session.expired' => "Your session timed out. Please sign in again.",
		];
		
		$error = "An unexpected error occurred. Please try again.";
		
		if(array_key_exists($code, $error_messages)) {
			$error = $error_messages[$code];
			
		} else {
			if(null != ($error_msg = $_SESSION['worker.auth.failed.error'] ?? null)) {
				$error = $error_msg;
				unset($_SESSION['worker.auth.failed.error']);
			}
		}
		
		return $error;
	}
	
	static function logFailedAuthentication(Model_Worker $unauthenticated_worker) {
		$ip_address = DevblocksPlatform::getClientIp() ?: null;
		
		if(null != ($user_agent = DevblocksPlatform::getClientUserAgent()) && is_array($user_agent)) {
			$user_agent_string = sprintf("%s%s%s",
				($user_agent['browser'] ?? '(unknown browser)'),
				!empty($user_agent['version']) ? (' ' . $user_agent['version']) : '',
				!empty($user_agent['platform']) ? (' for ' . $user_agent['platform']) : ''
			);
		} else {
			$user_agent_string = null;
		}
		
		/*
		 * Trigger worker.authenticate.failed automations
		 */
		
		if(($automation_event = DAO_AutomationEvent::getByName('worker.authenticate.failed'))) {
			$event_handler = DevblocksPlatform::services()->ui()->eventHandler();
			$error = null;
		
			$event_dict = DevblocksDictionaryDelegate::instance([]);
			$event_dict->set('client_ip', $ip_address);
			$event_dict->set('client_browser_name', $user_agent['browser'] ?? null);
			$event_dict->set('client_browser_platform', $user_agent['platform'] ?? null);
			$event_dict->set('client_browser_version', $user_agent['version'] ?? null);
		
			$event_dict->mergeKeys('worker_', DevblocksDictionaryDelegate::getDictionaryFromModel($unauthenticated_worker, CerberusContexts::CONTEXT_WORKER, ['customfields']));
		
			$initial_state = $event_dict->getDictionary(null, false);
			
			if(($handlers = $automation_event->getKata($event_dict, $error))) {
				$event_handler->handleEach(
					AutomationTrigger_WorkerAuthenticateFailed::ID,
					$handlers,
					$initial_state,
					$error
				);
			}
		}
		
		/*
		 * Log activity (worker.login.failed)
		 */
		
		$entry = [
			//{{ip}} failed to log in as {{target}} using {{user_agent}}
			'variables' => [
				'ip' => $ip_address ?? 'an unknown IP',
				'user_agent' => $user_agent_string ?? '(unknown user agent)',
			],
		];
		CerberusContexts::logActivity('worker.login.failed', CerberusContexts::CONTEXT_WORKER, $unauthenticated_worker->id, $entry);
	}
	
	function render() {
		$error = DevblocksPlatform::importGPC($_REQUEST['error'] ?? null, 'string', '');
		
		$response = DevblocksPlatform::getHttpResponse();
		$tpl = DevblocksPlatform::services()->template();
		
		$tpl->clearAllAssign();
		
		$csrf_token = $_SESSION['csrf_token'] ?? null;
		$tpl->assign('csrf_token', $csrf_token);
		
		if(!empty($error))
			$tpl->assign('error', $error);
		
		$stack = $response->path;
		array_shift($stack); // login
		$uri = array_shift($stack);
		
		switch($uri) {
			case NULL:
				$this->_routeLogin();
				break;
				
			case 'authenticate':
				$this->_routeAuthenticate();
				break;
				
			case 'mfa':
				$this->_routeMultiFactorAuth();
				break;
				
			case 'motd':
				$this->_routeMotd();
				break;
				
			case 'invite':
				$this->_routeInvite($stack);
				break;
			
			case 'consent':
				$this->_routeConsent();
				break;
			
			case 'authenticated':
				$this->_routeAuthenticated();
				break;
			
			case 'recover':
				$this->_routeRecover($stack);
				break;
			
			default:
				DevblocksPlatform::redirect(new DevblocksHttpRequest(['login']));
		}
	}
	
	private function _routeLogin() {
		$url = DevblocksPlatform::importGPC($_REQUEST['url'] ?? null, 'string', '');
		
		$login_state = CerbLoginWorkerAuthState::getInstance();
		
		// Only allow relative paths
		if($url) {
			if(
				($url_parts = parse_url($url))
				&& !array_diff(array_keys($url_parts), ['path','query'])
				&& array_key_exists('path', $url_parts)
				&& !DevblocksPlatform::strStartsWith($url_parts['path'], 'login')
			) {
				$login_state->pushRedirectUri($url, true);
			}
		}
		
		$tpl = DevblocksPlatform::services()->template();
		$tpl->assign('email', $login_state->getEmail());
		
		if(($sso_service_ids = DevblocksPlatform::getPluginSetting('cerberusweb.core', CerberusSettings::AUTH_SSO_SERVICE_IDS, CerberusSettingsDefaults::AUTH_SSO_SERVICE_IDS))) {
			$sso_services = DAO_ConnectedService::getIds(explode(',', $sso_service_ids));
			$tpl->assign('sso_services', $sso_services);
		}
		
		// Warn about old browsers
		$user_agent = DevblocksPlatform::getClientUserAgent();

		if(is_array($user_agent) && 'MSIE' == @$user_agent['browser']) {
			$tpl->assign('user_agent', $user_agent);
			$tpl->display('devblocks:cerberusweb.core::login/unsupported_browser.tpl');
			
		} else {
			$tpl->display('devblocks:cerberusweb.core::login/login_router.tpl');
		}
	}
	
	private function _routeAuthenticate() {
		$email = DevblocksPlatform::importGPC($_POST['email'] ?? null, 'string', '');
		$password = DevblocksPlatform::importGPC($_POST['password'] ?? null, 'string', '');
		
		$login_state = CerbLoginWorkerAuthState::getInstance()
			->setEmail($email)
			->clearAuthState()
			;
		
		// If no email/password, fail without further work
		if(!$email || !$password) {
			$query = ['error' => 'auth.failed'];
			DevblocksPlatform::redirect(new DevblocksHttpRequest(['login'], $query));
		}

		// If the email doesn't match a worker, run a dummy bcrypt verify so the
		// response time doesn't distinguish "no such email" from "wrong password"
		// (user enumeration via timing). The hash below was generated by
		// password_hash() at PASSWORD_DEFAULT cost; its plaintext is random and
		// was discarded, so password_verify() always returns false.
		if(!($unauthenticated_worker = DAO_Worker::getByEmail($email))) {
			password_verify($password, '$2y$12$jJTYvxXn40N9M5RxfCTncOZWELvy6.1gu.QqTAygrBOWCofB3HEpq');

			// Same delay as a wrong password for a real worker
			$query = ['error' => 'auth.failed'];
			DevblocksPlatform::redirect(new DevblocksHttpRequest(['login'], $query), 1);
		}
		
		// Check if worker is disabled, fail early
		if($unauthenticated_worker->is_disabled) {
			$query = ['error' => 'account.disabled'];
			DevblocksPlatform::redirect(new DevblocksHttpRequest(['login'], $query));
		}
		
		// Prevent brute force logins
		$recent_failed_logins = DAO_ContextActivityLog::getLatestEntriesByTarget(CerberusContexts::CONTEXT_WORKER, $unauthenticated_worker->id, 5, ['worker.login.failed'], time()-900);
		
		// More than 5 failed logins in the past 15 minutes
		if(is_array($recent_failed_logins) && count($recent_failed_logins) >= 5) {
			$query = ['error' => 'account.locked'];
			DevblocksPlatform::redirect(new DevblocksHttpRequest(['login'], $query), 1);
		}
		
		// Check credentials
		if($authenticated_worker = DAO_Worker::login($email, $password)) {
			$login_state
				->setWorker($authenticated_worker)
				->setIsPasswordAuthenticated(true)
				;
			
			DevblocksPlatform::redirect(new DevblocksHttpRequest(['login','authenticated']), 1);
			
		} else {
			self::logFailedAuthentication($unauthenticated_worker);
			
			$query = ['error' => 'auth.failed'];
			DevblocksPlatform::redirect(new DevblocksHttpResponse(['login'], $query), 1);
		}
	}
	
	private function _routeAuthenticated() {
		$login_state = CerbLoginWorkerAuthState::getInstance();
		$authenticated_worker = $login_state->getWorker();
		
		if(
			!($authenticated_worker instanceof Model_Worker)
			|| !$login_state->isAuthenticated(['ignore_mfa' => true])
		) {
			DevblocksPlatform::redirect(new DevblocksHttpRequest(['login']), 1);
		}

		// An AI worker can never hold an interactive session. This is the single funnel every path reaches --
		// password, MFA, SSO (SAML/OIDC) -- so the refusal lives here rather than being repeated per provider.
		// Deliberately its OWN check, not folded into is_password_disabled: clearing that flag must never be
		// enough to turn an agent into a login.
		if($authenticated_worker->is_ai) {
			$login_state->destroy();
			$query = ['error' => 'account.disabled'];
			DevblocksPlatform::redirect(new DevblocksHttpRequest(['login'], $query), 1);
		}
		
		// Never complete a login for a disabled worker, regardless of auth method
		if($authenticated_worker->is_disabled) {
			$login_state->clearAuthState();
			$query = ['error' => 'account.disabled'];
			DevblocksPlatform::redirect(new DevblocksHttpRequest(['login'], $query), 1);
		}
		
		// If we're doing a non-SSO login, check MFA
		if(!$login_state->isSSOAuthenticated()) {
			// Is MFA always required?
			if($authenticated_worker->is_mfa_required) {
				$login_state->setIsMfaRequired(true);
				
			// Or does the worker have MFA set up?
			} else if(null !== (DAO_WorkerPref::get($authenticated_worker->id, 'mfa.totp.seed', null))) {
				$login_state->setIsMfaRequired(true);
			}
			
			// MFA
			if($login_state->isMfaRequired() && !$login_state->isMfaAuthenticated()) {
				DevblocksPlatform::redirect(new DevblocksHttpRequest(['login','mfa']));
			}
		}
		
		// OAuth?
		if($login_state->isConsentRequired() && !$login_state->isConsentGiven()) {
			DevblocksPlatform::redirect(new DevblocksHttpRequest(['login','consent']));
		}
		
		if(!$login_state->isAutomationsTriggered())
			$this->_triggerWorkerAuthenticatedAutomations($authenticated_worker);
		
		// MOTD
		if($login_state->getMotd() && !$login_state->isMotdConfirmed())
			DevblocksPlatform::redirect(new DevblocksHttpRequest(['login', 'motd']));
		
		$this->_processAuthenticated($authenticated_worker);
	}
	
	private function _routeInvite(array $path=[]) {
		@$code = array_shift($path);
		
		// Do we have a logged in session?
		if((CerberusApplication::getActiveWorker()))
			return;
		
		$token = DAO_ConfirmationCode::getByCode('login.invite', $code);
		
		$login_state = CerbLoginWorkerAuthState::getInstance()
			->clearAuthState()
			;
		
		// Invalid or expired token
		if(empty($token) || $token->isExpired(DAO_ConfirmationCode::TTL_INVITE_SECS)) {
			$query = ['error' => 'confirm.invalid'];
			DevblocksPlatform::redirect(new DevblocksHttpRequest(['login','recover'], $query));
		}
		
		if(
			0 == (@$invite_worker_id = intval($token->meta['worker_id']))
			|| !($worker = DAO_Worker::get($invite_worker_id))
		) {
			$query = ['error' => 'confirm.invalid'];
			DevblocksPlatform::redirect(new DevblocksHttpRequest(['login'], $query));
		}
		
		if($worker->is_disabled) {
			$query = ['error' => 'account.disabled'];
			DevblocksPlatform::redirect(new DevblocksHttpRequest(['login'], $query));
		}
		
		if($worker->is_password_disabled) {
			$query = ['error' => 'confirm.invalid'];
			DevblocksPlatform::redirect(new DevblocksHttpRequest(['login'], $query));
		}
		
		if(DAO_Worker::hasAuth($worker->id)) {
			$query = ['error' => 'confirm.invalid'];
			DevblocksPlatform::redirect(new DevblocksHttpRequest(['login'], $query));
		}
		
		$worker_email = $worker->getEmailString();
		
		$recover_code = sprintf("%s:%s", $worker_email, $code);
		
		// Delete the one-time use confirmation code
		DAO_ConfirmationCode::delete($token->id);
		
		$login_state
			->setEmail($worker_email)
			->setParam('recover.code', $recover_code)
			->setParam('recover.code.given', $code)
			;
		
		DevblocksPlatform::redirect(new DevblocksHttpRequest(['login','recover','verify']));
	}
	
	private function _routeConsent() {
		$tpl = DevblocksPlatform::services()->template();
		$login_state = CerbLoginWorkerAuthState::getInstance();
		
		if(!$login_state->isAuthenticated())
			DevblocksPlatform::redirect(new DevblocksHttpResponse(['login']), 0);
		
		// Consent is only recorded from the posted form, so the global CSRF check applies
		if('POST' == DevblocksPlatform::getHttpMethod() && array_key_exists('accept', $_POST)) {
			$accept = DevblocksPlatform::importGPC($_POST['accept'] ?? null, 'integer', 0);
			$consent_id = DevblocksPlatform::importGPC($_POST['consent_id'] ?? null, 'string', '');
			
			$consent_params = $login_state->isConsentRequired();
			
			if(!is_array($consent_params))
				$consent_params = [];
			
			// Another authorization request may have replaced the one this form was showing. Show the
			// current one instead of recording an answer to something the worker hasn't seen.
			if(!$consent_id || !hash_equals(strval($consent_params['id'] ?? ''), $consent_id)) {
				$query = ['error' => 'consent.changed'];
				DevblocksPlatform::redirect(new DevblocksHttpRequest(['login','consent'], $query), 0);
			}
			
			$consent_scope_ids = array_map(function($scope) {
				return $scope->getIdentifier();
			}, $consent_params['scopes'] ?? []);
			
			$login_state
				->setWasConsentAsked(true)
				->setIsConsentGiven(boolval($accept))
				->setConsentGrantedFor([
					'client_id' => $consent_params['client_id'] ?? '',
					'scopes' => $consent_scope_ids,
				])
				;
			
			if(($login_post_url = $login_state->popRedirectUri())) {
				// Defense in depth: never follow an unvalidated redirect URI.
				if(CerbLoginWorkerAuthState::isSafeRedirectUri($login_post_url))
					DevblocksPlatform::redirectURL($login_post_url);
			}
			exit;
			
		} else {
			// Check which OAuth app ID wants consent
			$consent_params = $login_state->isConsentRequired();
			
			if(
				!is_array($consent_params) 
				|| !array_key_exists('client_id', $consent_params)
				|| !($oauth_app = DAO_OAuthApp::getByClientId($consent_params['client_id']))
				|| !(@$oauth_requested_scopes = $consent_params['scopes'])
			) {
				DevblocksPlatform::dieWithHttpError("Invalid OAuth client.");
			}
			
			/* @var $oauth_requested_scopes Cerb_OAuth2ScopeEntity[] */
			
			$tpl->assign('oauth_app', $oauth_app);
			$tpl->assign('consent_id', $consent_params['id'] ?? '');
			$tpl->assign('error', DevblocksPlatform::importGPC($_GET['error'] ?? null, 'string', ''));
			
			$scopes = [];
			
			foreach($oauth_requested_scopes as $requested_scope) {
				$scope_id = $requested_scope->getIdentifier();
				$scope = $oauth_app->getScope($scope_id);
				$scopes[$scope_id] = $scope;
			}
			
			$tpl->assign('scopes', $scopes);
			
			$tpl->display('devblocks:cerberusweb.core::login/auth/consent/oauth_consent.tpl');
		}
	}
	
	private function _routeMultiFactorAuth() {
		$action = DevblocksPlatform::importGPC($_REQUEST['action'] ?? null, 'string', null);
		
		$login_state = CerbLoginWorkerAuthState::getInstance();
		
		// Send back to the login form if they aren't authorized yet
		if(
			!($worker = $login_state->getWorker())
			|| !$login_state->isAuthenticated(['ignore_mfa' => true]) 
		) {
			$login_state->clearAuthState();
			DevblocksPlatform::redirect(new DevblocksHttpRequest(['login']), 1);
		}
		
		// Prevent brute force MFA (failures count across logins)
		$recent_failed_logins = DAO_ContextActivityLog::getLatestEntriesByTarget(CerberusContexts::CONTEXT_WORKER, $worker->id, 5, ['worker.login.failed'], time()-900);
		
		// More than 5 failed logins in the past 15 minutes
		if(is_array($recent_failed_logins) && count($recent_failed_logins) >= 5) {
			$login_state->clearAuthState();
			$query = ['error' => 'account.locked'];
			DevblocksPlatform::redirect(new DevblocksHttpRequest(['login'], $query), 1);
		}
		
		$setting_can_remember = DevblocksPlatform::getPluginSetting('cerberusweb.core', CerberusSettings::AUTH_MFA_ALLOW_REMEMBER, 0);
		$setting_remember_days = DevblocksPlatform::getPluginSetting('cerberusweb.core', CerberusSettings::AUTH_MFA_REMEMBER_DAYS, 0);
		
		$mfa_totp_seed = DAO_WorkerPref::get($worker->id, 'mfa.totp.seed', null);
		
		switch($action) {
			case 'new_otp':
				// Only allow setting if unconfigured
				if($mfa_totp_seed) {
					$query = ['error' => 'mfa.failed'];
					DevblocksPlatform::redirect(new DevblocksHttpRequest(['login','mfa'], $query));
				}
				
				$otp = DevblocksPlatform::importGPC($_REQUEST['otp'] ?? null, 'string', null);
				$otp_seed = $login_state->getParam('mfa.totp.seed');
				
				// If verified
				if(DevblocksPlatform::services()->mfa()->isAuthorized($otp, $otp_seed)) {
					DAO_WorkerPref::set($worker->id, 'mfa.totp.seed', $otp_seed);
					$login_state->setIsMfaAuthenticated(true);
					DevblocksPlatform::redirect(new DevblocksHttpRequest(['login','authenticated']));
				}
				
				// Otherwise
				$query = ['error' => 'mfa.failed'];
				DevblocksPlatform::redirect(new DevblocksHttpRequest(['login','mfa'], $query));
				
			default:
				$otp = DevblocksPlatform::importGPC($_REQUEST['otp'] ?? null, 'string', null);
				$remember_device = DevblocksPlatform::importGPC($_REQUEST['remember_device'] ?? null, 'integer', 0);
				
				if($otp) {
					// By default, the code is invalid
					$otp_is_valid = false;
					
					// Test the code
					if(DevblocksPlatform::services()->mfa()->isAuthorized($otp, $mfa_totp_seed))
						$otp_is_valid = true;
					
					// If the code failed, try a backup code
					if(!$otp_is_valid) {
						$backup_codes = DAO_WorkerPref::getAsJson($worker->id, 'mfa.totp.backup_codes') ?? [];
						
						if(is_array($backup_codes) && !empty($backup_codes) && false !== ($backup_idx = array_search($otp, $backup_codes))) {
							// Consume the used backup code
							array_splice($backup_codes, $backup_idx, 1);
							DAO_WorkerPref::setAsJson($worker->id, 'mfa.totp.backup_codes', $backup_codes);
							
							// Notify the worker when codes are running low
							if(count($backup_codes) <= 2) {
								DAO_Reminder::create([
									DAO_Reminder::NAME => 'Generate new MFA backup codes',
									DAO_Reminder::WORKER_ID => $worker->id,
									DAO_Reminder::REMIND_AT => time(),
								]);
							}
							$otp_is_valid = true;
						}
					}
					
					// If verified
					if($otp_is_valid) {
						$login_state->setIsMfaAuthenticated(true);
						
						if($setting_can_remember && $remember_device) {
							$encrypt = DevblocksPlatform::services()->encryption();
							$url_writer = DevblocksPlatform::services()->url();
							
							$remember_expires_at = time()+(86400 * $setting_remember_days);
							$remember_bin = pack('N2', $worker->id, time());
							$remember_value = $encrypt->encrypt($remember_bin);
							
							setcookie(
								'mfa:' . $worker->id,
								$remember_value,
								[
									'expires' => $remember_expires_at,
									'path' => DEVBLOCKS_WEBPATH,
									'domain' => '',
									'secure' => $url_writer->isSSL(),
									'httponly' => true,
									'samesite' => 'Lax',
								]
							);
						}
						
						DevblocksPlatform::redirect(new DevblocksHttpRequest(['login','authenticated']));
						
					} else {
						// Failed TOTP challenge
						self::logFailedAuthentication($worker);
						
						$login_state
							->setIsMfaAuthenticated(false)
							->setParamIncr('mfa.fail_count', 1)
							;
						
						if($login_state->getParam('mfa.fail_count') > 2) {
							$login_state
								->clearAuthState()
								->clearRedirectUris()
								;

							$query = ['error' => 'mfa.failed'];
							DevblocksPlatform::redirect(new DevblocksHttpRequest(['login'], $query), 1);
						}
						
						$query = ['error' => 'mfa.failed'];
						DevblocksPlatform::redirect(new DevblocksHttpRequest(['login','mfa'], $query), 1);
					}
					
				} else {
					// Is this device remembered?
					if($setting_can_remember && array_key_exists('mfa:'.$worker->id, $_COOKIE)) {
						$encrypt = DevblocksPlatform::services()->encryption();
						if(($remember_params = @unpack('Nworker_id/Ncreated_at', $encrypt->decrypt($_COOKIE['mfa:' . $worker->id])))) {
							$remember_worker_id = $remember_params['worker_id'] ?? null;
							$remember_created_at = $remember_params['created_at'] ?? null;
							$remember_expires_at = $remember_created_at + (86400 * $setting_remember_days);
							
							if(
								$worker->id == $remember_worker_id 
								&& $remember_expires_at > time()
							) {
								$login_state->setIsMfaAuthenticated(true);
								DevblocksPlatform::redirect(new DevblocksHttpRequest(['login','authenticated']));
							}
						}
					}
					
					$tpl = DevblocksPlatform::services()->template();
					$tpl->assign('setting_mfa_can_remember', $setting_can_remember);
					$tpl->assign('setting_mfa_remember_days', $setting_remember_days);
					
					// Is MFA/TOTP configured for this worker?
					if($mfa_totp_seed) {
						$tpl->display('devblocks:cerberusweb.core::login/auth/mfa/totp.tpl');
						
					} else {
						// Do we need to generate a new TOTP seed?
						if(null == ($seed = $login_state->getParam('mfa.totp.seed'))) {
							$seed = DevblocksPlatform::services()->mfa()->generateMultiFactorOtpSeed(24);
							$login_state->setParam('mfa.totp.seed', $seed);
						}
						
						$tpl->assign('seed_name', $worker->getEmailString());
						$tpl->assign('seed', $seed);
						
						$tpl->display('devblocks:cerberusweb.core::login/auth/mfa/totp_setup.tpl');
					}
				}
				break;
		}
	}
	
	private function _routeMotd() {
		$tpl = DevblocksPlatform::services()->template();
		$login_state = CerbLoginWorkerAuthState::getInstance();
		
		if(!$login_state->isAuthenticated()) {
			$login_state->clearAuthState();
			DevblocksPlatform::redirect(new DevblocksHttpResponse(['login']), 0);
		}
		
		if(array_key_exists('accept', $_POST)) {
			$accept = DevblocksPlatform::importGPC($_POST['accept'] ?? null, 'integer', 0);
			
			if($accept) {
				$login_state->setIsMotdConfirmed(boolval($accept));
				DevblocksPlatform::redirect(new DevblocksHttpRequest(['login','authenticated']));
				
			} else {
				$login_state->clearAuthState();
				DevblocksPlatform::redirect(new DevblocksHttpResponse(['login']), 0);
			}
			
		} else {
			if(
				!($motd = $login_state->getMotd())
				|| !is_array($motd)
				|| !($motd['message'] ?? null)
			) {
				$login_state->setIsMotdConfirmed(true);
				DevblocksPlatform::redirect(new DevblocksHttpRequest(['login','authenticated']));
			}
			
			// Parse Markdown and sanitize HTML
			$motd_message = DevblocksPlatform::purifyHTML(
				DevblocksPlatform::parseMarkdown($motd['message'])
			);
			
			$tpl->assign('motd_button', $motd['button'] ?? '');
			$tpl->assign('motd_message', $motd_message);
			
			$tpl->display('devblocks:cerberusweb.core::login/auth/motd/motd.tpl');
		}
	}
	
	private function _routeRecover(array $path=[]) {
		@$uri = array_shift($path);
		
		$tpl = DevblocksPlatform::services()->template();
		$cache = DevblocksPlatform::services()->cache();
		$login_state = CerbLoginWorkerAuthState::getInstance();
		
		switch($uri) {
			default:
				$email = DevblocksPlatform::importGPC($_REQUEST['email'] ?? null, 'string', '');
				
				$login_state
					->setEmail('')
					->clearAuthState()
					;
				
				if(!$email) {
					$tpl->display('devblocks:cerberusweb.core::login/recover/recover_email.tpl');
					
				} else {
					$validation = DevblocksPlatform::services()->validation();
					
					$validation
						->addField('email', 'Email')
						->string()
						->setNotEmpty(true)
						->setRequired(true)
						->addValidator($validation->validators()->email())
						;
					
					$error = null;
					$fields = [
						'email' => $email,
					];
					
					if(!$validation->validateAll($fields, $error)) {
						$login_state->clearAuthState();
						
						$query = ['error' => 'email.invalid'];
						DevblocksPlatform::redirect(new DevblocksHttpRequest(['login','recover'], $query), 0);
					}
					
					$login_state
						->setEmail($email)
						->unsetParam('recover.code')
						->unsetParam('recover.code.given')
						->unsetParam('recover.code.sent_at')
						;
					
					// Not a worker, or disabled worker, fake having sent the code
					if(
						!($unauthenticated_worker = DAO_Worker::getByEmail($email))
						|| $unauthenticated_worker->is_disabled
						|| $unauthenticated_worker->is_password_disabled
					) {
						// Do nothing for invalid emails
						
					} else {
						// This is rate-limited
						$cache_key = sprintf('recover:worker:%d', $unauthenticated_worker->id);
						
						if(!$cache->load($cache_key)) {
							$labels = $values = $worker_labels = $worker_values = [];
							CerberusContexts::getContext(CerberusContexts::CONTEXT_WORKER, $unauthenticated_worker, $worker_labels, $worker_values, '', true, true);
							CerberusContexts::merge('worker_', null, $worker_labels, $worker_values, $labels, $values);
							
							$values['code'] = CerberusApplication::generatePassword(8);
							$values['ip'] = DevblocksPlatform::getClientIp();
							
							$recover_code = $unauthenticated_worker->getEmailString() . ':' . $values['code'];
							
							CerberusApplication::sendEmailTemplate($unauthenticated_worker->getEmailString(), 'worker_recover', $values);
							
							$cache->save(time(), $cache_key, [], 1800);
							
							$login_state->setParam('recover.code.sent_at', time());
							$login_state->setParam('recover.code', $recover_code);
						}
					}
					
					DevblocksPlatform::redirect(new DevblocksHttpRequest(['login','recover','code']), 0);
				}
				break;
				
			case 'code':
				$code = DevblocksPlatform::importGPC($_REQUEST['code'] ?? null, 'string', '');
				
				$login_state
					->unsetParam('recover.code.given')
					;
				
				if(!($email = $login_state->getEmail())) {
					DevblocksPlatform::redirect(new DevblocksHttpRequest(['login','recover']), 0);
				}
				
				if(!$code) {
					$tpl->assign('email', $email);
					$tpl->display('devblocks:cerberusweb.core::login/recover/recover_code.tpl');
					
				} else {
					$login_state
						->setParam('recover.code.given', $code)
						;
					
					if(
						null === ($saved_code = $login_state->getParam('recover.code', null))
						|| !hash_equals((string) $saved_code, sprintf('%s:%s', $login_state->getEmail(), $code))
					) {
						$login_state
							->setParamIncr('recover.fail_count', 1)
							;
						
						// Too many bad guesses
						if($login_state->getParam('recover.fail_count') > 2) {
							$login_state
								->clearAuthState()
								->clearRedirectUris()
								;

							$query = [ 'error' =>  'auth.failed'];
							DevblocksPlatform::redirect(new DevblocksHttpRequest(['login','recover'], $query), 0);
							
						} else {
							$query = [ 'error' =>  'auth.failed'];
							DevblocksPlatform::redirect(new DevblocksHttpRequest(['login','recover','code'], $query), 0);
						}
					}
					
					// Is the recovery code too old?
					if(time() - $login_state->getParam('recover.code.sent_at', 0) > 600) {
						$query = [ 'error' =>  'auth.expired'];
						DevblocksPlatform::redirect(new DevblocksHttpRequest(['login','recover'], $query), 0);
					}
					
					DevblocksPlatform::redirect(new DevblocksHttpRequest(['login','recover','verify']), 0);
				}
				break;
				
			case 'verify':
				if(
					!($email = $login_state->getEmail())
					|| !($unauthenticated_worker = DAO_Worker::getByEmail($email))
					|| null === ($recover_code = $login_state->getParam('recover.code', null))
					|| null === ($recover_code_given = $login_state->getParam('recover.code.given', null))
					|| !hash_equals((string) $recover_code, sprintf('%s:%s', $login_state->getEmail(), $recover_code_given))
				) {
					DevblocksPlatform::redirect(new DevblocksHttpRequest(['login','recover']), 0);
				}

				$login_state
					->setParam('recover.verified', false)
					;

				// Is the recovery code too old?
				if(time() - $login_state->getParam('recover.code.sent_at', 0) > 600) {
					$login_state->clearAuthState();
					$query = [ 'error' =>  'auth.expired'];
					DevblocksPlatform::redirect(new DevblocksHttpRequest(['login','recover'], $query), 0);
				}

				// Prevent brute force verification (failures count across logins)
				$recent_failed_logins = DAO_ContextActivityLog::getLatestEntriesByTarget(CerberusContexts::CONTEXT_WORKER, $unauthenticated_worker->id, 5, ['worker.login.failed'], time()-900);

				// More than 5 failed logins in the past 15 minutes
				if(is_array($recent_failed_logins) && count($recent_failed_logins) >= 5) {
					$login_state->clearAuthState();
					$query = ['error' => 'account.locked'];
					DevblocksPlatform::redirect(new DevblocksHttpRequest(['login'], $query), 1);
				}

				$failedVerification = function() use ($login_state, $unauthenticated_worker) {
					self::logFailedAuthentication($unauthenticated_worker);

					$login_state
						->setParamIncr('recover.verify.fail_count', 1)
						;

					$query = [ 'error' =>  'auth.failed'];

					// Too many bad guesses
					if($login_state->getParam('recover.verify.fail_count') > 2) {
						$login_state->clearAuthState();
						DevblocksPlatform::redirect(new DevblocksHttpRequest(['login','recover'], $query), 1);
					}

					DevblocksPlatform::redirect(new DevblocksHttpRequest(['login','recover','verify'], $query), 1);
				};

				// MFA?
				if(null !== ($mfa_totp_seed = DAO_WorkerPref::get($unauthenticated_worker->id, 'mfa.totp.seed', null))) {
					$otp = DevblocksPlatform::importGPC($_REQUEST['otp'] ?? null, 'string', '');
					
					if(!$otp) {
						$tpl->display('devblocks:cerberusweb.core::login/recover/recover_verify_otp.tpl');
						
					} else {
						// OTP verified
						if(DevblocksPlatform::services()->mfa()->isAuthorized($otp, $mfa_totp_seed)) {
							$login_state
								->setParam('recover.verified', true)
								;
							
							DevblocksPlatform::redirect(new DevblocksHttpRequest(['login','recover','reset']), 0);
							
						} else { // Failed
							$failedVerification();
						}
					}
					
				// Secret questions?
				} else {
					@$secret_questions = @json_decode(DAO_WorkerPref::get($unauthenticated_worker->id, 'login.recover.secret_questions', '[]'), true);
					$secret_answers = DevblocksPlatform::importGPC($_REQUEST['secrets'] ?? null, 'array', []);
					
					if(!is_array($secret_questions))
						$secret_questions = [];
					
					// A question with a prompt or an answer is configured
					$secret_questions = array_filter($secret_questions, function($arr) {
						return is_array($arr) && (strlen($arr['q'] ?? '') || strlen($arr['a'] ?? ''));
					});
					
					// No MFA and no secret questions
					if(!$secret_questions) {
						$login_state
							->setParam('recover.verified', true)
							;
						
						DevblocksPlatform::redirect(new DevblocksHttpRequest(['login','recover','reset']));
						
					} else {
						if(!$secret_answers) {
							if($secret_questions) {
								$tpl->assign('secret_questions', $secret_questions);
							}
							
							$tpl->display('devblocks:cerberusweb.core::login/recover/recover_verify_secrets.tpl');
							
						} else {
							// Test secret challenges
							$answers_needed = 0;
							$answers_correct = 0;
							
							foreach($secret_questions as $idx => $question) {
								$answers_needed++;
								
								// Fail closed on an incomplete question
								if(0 == strlen($question['q'] ?? '') || 0 == strlen($question['a'] ?? ''))
									continue;
								
								// Wrong answer?
								if(hash_equals((string) $question['a'], (string) ($secret_answers[$idx] ?? '')))
									$answers_correct++;
							}
							
							// If everything was correct
							if($answers_needed && $answers_needed == $answers_correct) {
								$login_state
									->setParam('recover.verified', true)
									;
								
								DevblocksPlatform::redirect(new DevblocksHttpRequest(['login','recover','reset']));
								
							} else { // Otherwise, we had some wrong answers
								$failedVerification();
							}
						}
					}
				}
				break;
				
			case 'reset':
				if(
					!($email = $login_state->getEmail())
					|| !($unauthenticated_worker = DAO_Worker::getByEmail($email))
					|| null === ($recover_code = $login_state->getParam('recover.code', null))
					|| null === ($recover_code_given = $login_state->getParam('recover.code.given', null))
					|| !hash_equals((string) $recover_code, sprintf('%s:%s', $login_state->getEmail(), $recover_code_given))
					|| true !== $login_state->getParam('recover.verified', false)
				) {
					DevblocksPlatform::redirect(new DevblocksHttpRequest(['login','recover']), 0);
				}
				
				$password = DevblocksPlatform::importGPC($_POST['password'] ?? null, 'string', '');
				
				if(!$password) {
					$tpl->display('devblocks:cerberusweb.core::login/recover/recover_reset.tpl');
					
				} else {
					$password_verify = DevblocksPlatform::importGPC($_POST['password_verify'] ?? null, 'string', '');
					
					$validation = DevblocksPlatform::services()->validation();
					
					$validation
						->addField('password', 'Password')
						->string()
						->setRequired(true)
						->setMinLength(8)
						->setMaxLength(1024)
						;
					
					$validation
						->addField('password_verify', 'Verified password')
						->string()
						->setPossibleValues([$password])
						;
					
					$error = null;
					$fields = [
						'password' => $password,
						'password_verify' => $password_verify,
					];
					
					if(!$validation->validateAll($fields, $error)) {
						$query = [ 'error' =>  'password.invalid'];
						DevblocksPlatform::redirect(new DevblocksHttpRequest(['login','recover','reset'], $query));
					}
					
					// Success

					DAO_Worker::setAuth($unauthenticated_worker->id, $password);

					// Evict any existing sessions for this worker (including a stolen
					// cookie that prompted the reset). The current request is in an
					// unauthenticated recover session, so it isn't affected.
					Cerb_DevblocksSessionHandler::destroyByWorkerIds($unauthenticated_worker->id);

					$cache_key = sprintf('recover:worker:%d', $unauthenticated_worker->id);
					$cache->remove($cache_key);

					$login_state
						->clearAuthState()
						;
					DevblocksPlatform::redirect(new DevblocksHttpRequest(['login']), 0);
				}
				break;
		}
	}
	
	private function _triggerWorkerAuthenticatedAutomations(Model_Worker $authenticated_worker) {
		$event_handler = DevblocksPlatform::services()->ui()->eventHandler();
		$login_state = CerbLoginWorkerAuthState::getInstance();
		
		$ip_address = DevblocksPlatform::getClientIp() ?: null;
		
		if (!($user_agent = DevblocksPlatform::getClientUserAgent()))
			$user_agent = [];
		
		/*
		 * worker.authenticated automations
		 */
		
		if (($automation_event = DAO_AutomationEvent::getByName('worker.authenticated'))) {
			$error = null;
			
			$event_dict = DevblocksDictionaryDelegate::instance([]);
			$event_dict->set('client_ip', $ip_address);
			$event_dict->set('client_browser_name', $user_agent['browser'] ?? null);
			$event_dict->set('client_browser_platform', $user_agent['platform'] ?? null);
			$event_dict->set('client_browser_version', $user_agent['version'] ?? null);
			
			$event_dict->mergeKeys('worker_', DevblocksDictionaryDelegate::getDictionaryFromModel($authenticated_worker, CerberusContexts::CONTEXT_WORKER, ['customfields']));
			
			$initial_state = $event_dict->getDictionary(null, false);
			
			if (($handlers = $automation_event->getKata($event_dict, $error))) {
				$results = $event_handler->handleEach(
					AutomationTrigger_WorkerAuthenticated::ID,
					$handlers,
					$initial_state,
					$error,
					function (DevblocksDictionaryDelegate $result) {
						// Continue unless we denied the login
						return false == $result->getKeyPath('__return.deny');
					},
				);
				
				foreach ($results as $result) {
					/** @var DevblocksDictionaryDelegate $result */
					// Are we rejecting the login?
					if (null != ($deny = $result->getKeyPath('__return.deny'))) {
						$login_state->clearAuthState();
						$query = ['error' => 'auth.custom'];
						$_SESSION['worker.auth.failed.error'] = $deny;
						DevblocksPlatform::redirect(new DevblocksHttpRequest(['login'], $query));
					}
					
					// Do we have a MOTD?
					if(($motd = $result->getKeyPath('__return.motd')) && is_array($motd)) {
						$login_state->setMotd($motd);
						$login_state->setIsMotdConfirmed(false);
					}
				}
			}
		}
		
		$login_state->setIsAutomationsTriggered(true);
	}
	
	private function _processAuthenticated(Model_Worker $authenticated_worker) {
		$login_state = CerbLoginWorkerAuthState::getInstance();
		$session = DevblocksPlatform::services()->session();
		
		$ip_address = DevblocksPlatform::getClientIp() ?: null;
		
		if(null != ($user_agent = DevblocksPlatform::getClientUserAgent())) {
			$user_agent_string = sprintf("%s%s%s",
				$user_agent['browser'],
				!empty($user_agent['version']) ? (' ' . $user_agent['version']) : '',
				!empty($user_agent['platform']) ? (' for ' . $user_agent['platform']) : ''
			);
		} else {
			$user_agent_string = null;
		}
		
		// Generate a new session cookie after login
		session_regenerate_id(true);
		
		$visit = new CerberusVisit();
		$visit->setWorker($authenticated_worker);
		
		$session->setVisit($visit);
		
		// Generate a new CSRF token for the session
		$_SESSION['csrf_token'] = CerberusApplication::generatePassword(128);
		
		// Flush views
		DAO_WorkerViewModel::flush($authenticated_worker->id);
		
		// Flush caches
		DAO_WorkerRole::clearWorkerCache($authenticated_worker->id);
		
		/*
		 * Log activity (worker.logged_in)
		 */
		$entry = [
			//{{actor}} logged in from {{ip}} using {{user_agent}}
			'variables' => [
				'ip' => $ip_address ?? 'an unknown IP',
				'user_agent' => $user_agent_string ?? '(unknown user agent)',
				],
		];
		CerberusContexts::logActivity('worker.logged_in', null, null, $entry);
		
		$login_post_url = $login_state->popRedirectUri();
		$login_state->destroy();

		// Defense in depth: never follow an unvalidated redirect URI.
		// Producers (e.g. SAML RelayState) validate before pushing too.
		if($login_post_url && !CerbLoginWorkerAuthState::isSafeRedirectUri($login_post_url))
			$login_post_url = null;

		if($login_post_url) {
			if(DevblocksPlatform::strStartsWith($login_post_url, 'internal/redirectRead/')) {
				$url_parts = explode('/', $login_post_url);
				$login_post_url = DevblocksPlatform::services()->url()->write('c=internal&a=redirectRead&id=' . intval(array_pop($url_parts)), true);
			}
			
			if(DevblocksPlatform::strStartsWith($login_post_url, ['http:','https:'])) {
				DevblocksPlatform::redirectURL($login_post_url, 1);
				
			} else {
				$login_post_url_parts = parse_url($login_post_url);
				
				$redirect_path = explode('/', $login_post_url_parts['path']);
				$redirect_query = DevblocksPlatform::strParseQueryString(@$login_post_url_parts['query']);
				
				// Sanitize (only allow 'q')
				$redirect_query = array_intersect_key($redirect_query, ['q' => true]);
				
				// Only valid pages
				if($redirect_path && is_array($redirect_path)) {
					$redirect_uri = current($redirect_path);
					
					if(!in_array($redirect_uri, ['explore']) && !CerberusApplication::getPageManifestByUri($redirect_uri)) {
						$redirect_path = [];
					}
				}
				
				$devblocks_response = new DevblocksHttpResponse($redirect_path, $redirect_query);
				DevblocksPlatform::redirect($devblocks_response, 1);
			}
			
		} else {
			$devblocks_response = new DevblocksHttpResponse([]);
			DevblocksPlatform::redirect($devblocks_response, 1);
		}
	}
	
	private function _loginAction_signout() {
		if('POST' != DevblocksPlatform::getHttpMethod())
			DevblocksPlatform::dieWithHttpError('', 403);
		
		$scope = DevblocksPlatform::importGPC($_POST['scope'] ?? null, 'string', '');
		
		/*
		 * Log activity (worker.logged_out)
		 */
		$ip_address = DevblocksPlatform::getClientIp() ?: 'an unknown IP';
		
		$entry = [
			//{{actor}} logged out from {{ip}}
			'variables' => [
				'ip' => $ip_address,
			],
		];
		CerberusContexts::logActivity('worker.logged_out', null, null, $entry);
		
		$session = DevblocksPlatform::services()->session();
		
		switch($scope) {
			case 'all':
				if(null != ($active_worker = CerberusApplication::getActiveWorker()))
					Cerb_DevblocksSessionHandler::destroyByWorkerIds($active_worker->id);
				break;
				
			default:
				$session->clear();
				break;
		}
		
		DevblocksPlatform::redirect(new DevblocksHttpResponse(array('login')), 1);
	}
};
