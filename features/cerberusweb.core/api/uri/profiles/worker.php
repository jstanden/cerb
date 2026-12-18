<?php /** @noinspection PhpUnused */
/** @noinspection DuplicatedCode */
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

class PageSection_ProfilesWorker extends Extension_PageSection {
	function render() {
		$active_worker = CerberusApplication::getActiveWorker();
		
		$request = DevblocksPlatform::getHttpRequest();
		$stack = $request->path;
		@array_shift($stack); // profiles
		@array_shift($stack); // worker
		@$context_id = array_shift($stack);
		
		switch($context_id) {
			case 'me':
				$context_id = $active_worker->id;
				break;
				
			default:
				@$context_id = intval($context_id);
				break;
		}
		
		$context = CerberusContexts::CONTEXT_WORKER;
		
		Page_Profiles::renderProfile($context, $context_id, $stack);
	}
	
	function handleActionForPage(string $action, ?string $scope=null) {
		if('profileAction' == $scope) {
			switch ($action) {
				case 'savePeekJson':
					return $this->_profileAction_savePeekJson();
				case 'showBulkPopup':
					return $this->_profileAction_showBulkPopup();
				case 'startBulkUpdateJson':
					return $this->_profileAction_startBulkUpdateJson();
				case 'su':
					return $this->_profileAction_su();
				case 'suRevert':
					return $this->_profileAction_suRevert();
				case 'themeToggle':
					return $this->_profileAction_themeToggle();
				case 'viewExplore':
					return $this->_profileAction_viewExplore();
			}
		}
		return false;
	}
	
	private function _profileAction_savePeekJson() {
		$id = DevblocksPlatform::importGPC($_POST['id'] ?? null, 'integer');
		$view_id = DevblocksPlatform::importGPC($_POST['view_id'] ?? null, 'string');
		$delete = DevblocksPlatform::importGPC($_POST['do_delete'] ?? null, 'integer',0);

		$active_worker = CerberusApplication::getActiveWorker();
		
		if('POST' != DevblocksPlatform::getHttpMethod())
			DevblocksPlatform::dieWithHttpError(null, 405);
		
		DevblocksPlatform::services()->http()->setHeader('Content-Type', 'application/json; charset=utf-8');
		
		try {
			if(!$active_worker || !$active_worker->is_superuser)
				throw new Exception_DevblocksAjaxValidationError(DevblocksPlatform::translate('error.core.no_acl.admin'));
	
			if(!empty($id) && !empty($delete)) {
				if(!$active_worker->hasPriv(sprintf("contexts.%s.delete", CerberusContexts::CONTEXT_WORKER)))
					throw new Exception_DevblocksAjaxValidationError(DevblocksPlatform::translate('error.core.no_acl.delete'));
				
				if(!($model = DAO_Worker::get($id)))
					throw new Exception_DevblocksAjaxValidationError(DevblocksPlatform::translate('error.core.record.not_found'));
				
				if(!Context_Worker::isDeletableByActor($model, $active_worker))
					throw new Exception_DevblocksAjaxValidationError(DevblocksPlatform::translate('error.core.no_acl.delete'));
				
				// Can't delete or disable self
				if($active_worker->id == $id)
					throw new Exception_DevblocksAjaxValidationError("You can't delete yourself.");
				
				CerberusContexts::logActivityRecordDelete(CerberusContexts::CONTEXT_WORKER, $model->id, $model->getName());
				
				DAO_Worker::delete($id);
				
				echo json_encode(array(
					'status' => true,
					'id' => $id,
					'view_id' => $view_id,
				));
				return true;
				
			} else {
				$first_name = DevblocksPlatform::importGPC($_POST['first_name'] ?? null, 'string');
				$last_name = DevblocksPlatform::importGPC($_POST['last_name'] ?? null, 'string');
				$aliases = DevblocksPlatform::importGPC($_POST['aliases'] ?? null, 'array', []);
				$aliases = implode("\n", array_filter(array_map('trim', $aliases))); // CerbUI.TagInput posts aliases[]; persist CRLF-delimited
				$title = DevblocksPlatform::importGPC($_POST['title'] ?? null, 'string');
				$email_id = DevblocksPlatform::importGPC($_POST['email_id'] ?? null, 'integer', 0);
				$email_ids = DevblocksPlatform::importGPC($_POST['email_ids'] ?? null, 'array:int', []);
				$dob = DevblocksPlatform::importGPC($_POST['dob'] ?? null, 'string', '');
				$location = DevblocksPlatform::importGPC($_POST['location'] ?? null, 'string', '');
				$mobile = DevblocksPlatform::importGPC($_POST['mobile'] ?? null, 'string', '');
				$phone = DevblocksPlatform::importGPC($_POST['phone'] ?? null, 'string', '');
				$gender = DevblocksPlatform::importGPC($_POST['gender'] ?? null, 'string', '');
				$at_mention_name = DevblocksPlatform::importGPC($_POST['at_mention_name'] ?? null, 'string');
				$language = DevblocksPlatform::importGPC($_POST['lang_code'] ?? null, 'string');
				$timezone = DevblocksPlatform::importGPC($_POST['timezone'] ?? null, 'string');
				$time_format = DevblocksPlatform::importGPC($_POST['time_format'] ?? null, 'string');
				$timeout_idle_secs = DevblocksPlatform::importGPC($_POST['timeout_idle_secs'] ?? null, 'int', 0);
				$calendar_id = DevblocksPlatform::importGPC($_POST['calendar_id'] ?? null, 'string');
				$is_superuser = DevblocksPlatform::importGPC($_POST['is_superuser'] ?? null, 'bit', 0);
				$disabled = DevblocksPlatform::importGPC($_POST['is_disabled'] ?? null, 'bit',0);
				$is_ai = DevblocksPlatform::importGPC($_POST['is_ai'] ?? null, 'bit', 0);
				$agent_post = DevblocksPlatform::importGPC($_POST['agent'] ?? null, 'array', []);
				$is_password_disabled = DevblocksPlatform::importGPC($_POST['is_password_disabled'] ?? null, 'bit',0);
				$is_mfa_required = DevblocksPlatform::importGPC($_POST['is_mfa_required'] ?? null, 'bit',0);
				$group_memberships = DevblocksPlatform::importGPC($_POST['group_memberships'] ?? null, 'array');
				
				$existing_worker = DAO_Worker::get($id);
				$profile_image_changed = false;
				$error = null;
				
				// The AI tab posts ordinary form fields; the tree is rebuilt here and the KATA emitted by the one
				// emitter every other KATA writer in Cerb uses. A second implementation in the browser would be a
				// second copy of rules that are easy to get subtly wrong -- when `@text:` is needed, that a `#`
				// mid-value is ordinary text, that an empty object is a childless key.
				//
				// Emitted and checked BEFORE anything is written: the config lives on the `agent` satellite
				// rather than on `worker`, so a failure after the worker save would leave the worker updated and
				// the config silently dropped -- the one outcome that reads as "it worked".
				$agent_config_kata = '';
				
				if($is_ai) {
					$agent_config_model = Cerb\Agent\Config::fromForm(
						DAO_Agent::get($id)['config'] ?? [],
						$agent_post,
						$this->_getAgentFormRefs($agent_post),
						array_keys(Cerb\Agent\Pane\Components::getSurfaceCatalog()),
						array_keys(Cerb\Agent\Cli::getNamespaces())
					);
					
					$kata = DevblocksPlatform::services()->kata();
					$agent_config_kata = $kata->emit($agent_config_model);
					
					if('' !== $agent_config_kata && false === $kata->validate($agent_config_kata, CerberusApplication::kataSchemas()->agent(), $error))
						throw new Exception_DevblocksAjaxValidationError(sprintf("AI configuration: %s", $error));
				}
				
				// ============================================
				// Defaults
				
				if(empty($first_name))
					$first_name = "Anonymous";
				
				if(!in_array($gender, array('M','F','')))
					$gender = '';
				
				$dob_ts = null;
				
				if(!empty($dob) && false == ($dob_ts = strtotime($dob . ' 00:00 GMT')))
					$dob_ts = null;
				
				$is_superuser = ($active_worker->is_superuser && $is_superuser) ? 1 : 0;
				
				// ============================================
				// Validation
				
				if(empty($id)) {
					$fields = [
						DAO_Worker::AT_MENTION_NAME => $at_mention_name,
						DAO_Worker::DOB => (null == $dob_ts) ? null : gmdate('Y-m-d', $dob_ts),
						DAO_Worker::EMAIL_ID => $email_id,
						DAO_Worker::IS_AI => $is_ai,
						DAO_Worker::FIRST_NAME => trim($first_name),
						DAO_Worker::GENDER => $gender,
						DAO_Worker::IS_DISABLED => $disabled,
						DAO_Worker::IS_MFA_REQUIRED => $is_mfa_required,
						DAO_Worker::IS_PASSWORD_DISABLED => $is_password_disabled,
						DAO_Worker::IS_SUPERUSER => $is_superuser,
						DAO_Worker::LANGUAGE => $language,
						DAO_Worker::LAST_NAME => trim($last_name),
						DAO_Worker::LOCATION => $location,
						DAO_Worker::MOBILE => $mobile,
						DAO_Worker::PHONE => $phone,
						DAO_Worker::TIME_FORMAT => $time_format,
						DAO_Worker::TIMEZONE => $timezone,
						DAO_Worker::TIMEOUT_IDLE_SECS => $timeout_idle_secs,
						DAO_Worker::TITLE => $title,
					];
					
					// Update alternate email addresses. Filter empties: an AI has no primary address, and a
					// literal 0 in the list is meaningless.
					$fields[DAO_Worker::_EMAIL_IDS] = array_values(array_filter(array_unique(array_merge($email_ids, [$email_id]))));
					
					if(!DAO_Worker::validate($fields, $error))
						throw new Exception_DevblocksAjaxValidationError($error);
					
					if(!DAO_Worker::onBeforeUpdateByActor($active_worker, $fields, null, $error))
						throw new Exception_DevblocksAjaxValidationError($error);
					
					if(!($id = DAO_Worker::create($fields)))
						return false;
					
					DAO_Worker::updateGroupMemberships($id, $group_memberships);
					DAO_Worker::onUpdateByActor($active_worker, $fields, $id);
					
					CerberusContexts::logActivityRecordCreate(CerberusContexts::CONTEXT_WORKER, [$id]);
					
					// View marquee
					if(!empty($id) && !empty($view_id)) {
						C4_AbstractView::setMarqueeContextCreated($view_id, CerberusContexts::CONTEXT_WORKER, $id);
					}
					
				} else {
					// Update
					$fields = [
						DAO_Worker::AT_MENTION_NAME => $at_mention_name,
						DAO_Worker::DOB => (null == $dob_ts) ? null : gmdate('Y-m-d', $dob_ts),
						DAO_Worker::EMAIL_ID => $email_id,
						DAO_Worker::IS_AI => $is_ai,
						DAO_Worker::FIRST_NAME => $first_name,
						DAO_Worker::GENDER => $gender,
						DAO_Worker::IS_DISABLED => $disabled,
						DAO_Worker::IS_MFA_REQUIRED => $is_mfa_required,
						DAO_Worker::IS_PASSWORD_DISABLED => $is_password_disabled,
						DAO_Worker::IS_SUPERUSER => $is_superuser,
						DAO_Worker::LANGUAGE => $language,
						DAO_Worker::LAST_NAME => $last_name,
						DAO_Worker::LOCATION => $location,
						DAO_Worker::MOBILE => $mobile,
						DAO_Worker::PHONE => $phone,
						DAO_Worker::TIME_FORMAT => $time_format,
						DAO_Worker::TIMEZONE => $timezone,
						DAO_Worker::TIMEOUT_IDLE_SECS => $timeout_idle_secs,
						DAO_Worker::TITLE => $title,
					];
					
					// Update alternate email addresses. Filter empties: an AI has no primary address, and a
					// literal 0 in the list is meaningless.
					$fields[DAO_Worker::_EMAIL_IDS] = array_values(array_filter(array_unique(array_merge($email_ids, [$email_id]))));
					
					if(!DAO_Worker::validate($fields, $error, $id))
						throw new Exception_DevblocksAjaxValidationError($error);
					
					if(!DAO_Worker::onBeforeUpdateByActor($active_worker, $fields, $id, $error))
						throw new Exception_DevblocksAjaxValidationError($error);
					
					// Update worker
					DAO_Worker::update($id, $fields);
					DAO_Worker::updateGroupMemberships($id, $group_memberships);
					DAO_Worker::onUpdateByActor($active_worker, $fields, $id);
				}
				
				// Create a new calendar for this worker?
				if('new' == $calendar_id) {
					$fields = array(
						DAO_Calendar::NAME => sprintf("%s%s's Calendar", $first_name, $last_name ? (' ' . $last_name) : ''),
						DAO_Calendar::OWNER_CONTEXT => CerberusContexts::CONTEXT_WORKER,
						DAO_Calendar::OWNER_CONTEXT_ID => $id,
						DAO_Calendar::PARAMS_JSON => json_encode(array(
							"manual_disabled" => "0",
							"sync_enabled" => "0",
							"start_on_mon" => "1",
							"hide_start_time" => "0",
							"color_available" => "#A0D95B",
							"color_busy" => "#C8C8C8",
							"series" => array(
								array("datasource"=>""),
								array("datasource"=>""),
								array("datasource"=>""),
							)
						)),
						DAO_Calendar::UPDATED_AT => time(),
					);
					$calendar_id = DAO_Calendar::create($fields);
					
				} else {
					if(($calendar = DAO_Calendar::get($calendar_id))) {
						$calendar_id = intval($calendar->id);
					} else {
						$calendar_id = 0;
					}
				}
				
				if($existing_worker && $existing_worker->calendar_id != $calendar_id)
					DAO_Worker::update($id, [DAO_Worker::CALENDAR_ID => $calendar_id]);
				
				$label = null;
				
				if($id) {
					if(!($updated_worker = DAO_Worker::get($id)))
						throw new Exception_DevblocksAjaxValidationError("Failed to create the worker record.");
					
					// Passwords
					if($is_password_disabled) {
						DAO_Worker::setAuth($id, null);
					}
					
					// Are we sending an invite? Never for an AI -- it has no mailbox and can't log in anyway.
					if(
						!$is_ai
						&& (
							// Are they a new record?
							!$existing_worker
							// Or are we re-enabling passwords on an existing worker?
							|| (!$is_password_disabled && $existing_worker->is_password_disabled && !DAO_Worker::hasAuth($updated_worker->id))
						)
					) {
						$url = DevblocksPlatform::services()->url();
						
						$invite_code = CerberusApplication::generatePassword(64);
						
						$fields = [
							DAO_ConfirmationCode::CONFIRMATION_CODE => $invite_code,
							DAO_ConfirmationCode::CREATED => time(),
							DAO_ConfirmationCode::NAMESPACE_KEY => 'login.invite',
							DAO_ConfirmationCode::META_JSON => json_encode([
								'worker_id' => $updated_worker->id,
							]),
						];
						DAO_ConfirmationCode::create($fields);
						
						$labels = $values = $worker_labels = $worker_values = [];
						CerberusContexts::getContext(CerberusContexts::CONTEXT_WORKER, $updated_worker, $worker_labels, $worker_values, '', true, true);
						CerberusContexts::merge('worker_', null, $worker_labels, $worker_values, $labels, $values);
						
						$values['url'] = $url->write('c=login&a=invite', true) . '/' . $invite_code;
						
						CerberusApplication::sendEmailTemplate($updated_worker->getEmailString(), 'worker_invite', $values);
					}
					
					if($is_ai) {
						// Already validated above, so a false here is a database problem, not authoring.
						if(!DAO_Agent::setConfigKata($updated_worker->id, $agent_config_kata, $error))
							throw new Exception_DevblocksAjaxValidationError(sprintf("AI configuration: %s", $error));
					} else {
						DAO_Agent::deleteByWorkerIds([$updated_worker->id]);
					}

					// Custom field saves
					$field_ids = DevblocksPlatform::importGPC($_POST['field_ids'] ?? null, 'array', []);
					if(!DAO_CustomFieldValue::handleFormPost(CerberusContexts::CONTEXT_WORKER, $updated_worker->id, $field_ids, $error))
						throw new Exception_DevblocksAjaxValidationError($error);
					
					// Aliases
					DAO_ContextAlias::set(CerberusContexts::CONTEXT_WORKER, $updated_worker->id, DevblocksPlatform::parseCrlfString(sprintf("%s%s", $first_name, $last_name ? (' '.$last_name) : '') . "\n" . $aliases));
					
					// Avatar image
					$avatar_image = DevblocksPlatform::importGPC($_POST['avatar_image'] ?? null, 'string', '');
					$profile_image_changed = DAO_ContextAvatar::upsertWithImage(CerberusContexts::CONTEXT_WORKER, $updated_worker->id, $avatar_image);
					
					// Flush caches
					DAO_WorkerRole::clearWorkerCache($updated_worker->id);
					
					$label = $updated_worker->getName();
				}
			}
			
			$event_data = [
				'status' => true,
				'id' => $id,
				'label' => $label,
				'view_id' => $view_id,
			];
			
			if($profile_image_changed) {
				$url_writer = DevblocksPlatform::services()->url();
				$type = 'worker';
				$event_data['record_image_url'] =
					$url_writer->write(sprintf('c=avatars&type=%s&id=%d', rawurlencode($type), $id), true)
					. '?v=' . time()
				;
			}
			
			echo json_encode($event_data);
			return true;
			
		} catch (Exception_DevblocksAjaxValidationError $e) {
			echo json_encode([
				'status' => false,
				'error' => $e->getMessage(),
				'field' => $e->getFieldName(),
			]);
			return true;
			
		} catch (Exception $e) {
			echo json_encode([
				'status' => false,
				'error' => 'An error occurred.',
			]);
			return true;
		}
	}
	
	/**
	 * The record ids the AI tab posted, resolved to the NAMES the config keys on.
	 *
	 * A `CerbUI.RecordChooser` posts ids; KATA references a filesystem, a tool, and an automation by name,
	 * because a name is what survives an export. Resolving happens here, once for every scope at a time, so
	 * `Config::fromForm()` stays free of DAOs -- and so a form with eight scopes costs three queries, not
	 * twenty-four.
	 *
	 * @return array `{filesystems: {id => name}, tools: {id => name}, automations: {id => name}}`
	 */
	private function _getAgentFormRefs(array $post) : array {
		$scopes = [$post];
		
		foreach(($post['components'] ?? []) as $block) {
			if(is_array($block))
				$scopes[] = $block;
		}
		
		$mount_ids = [];
		$tool_ids = [];
		$automation_ids = [];
		
		foreach($scopes as $scope) {
			$mount_ids = array_merge($mount_ids, DevblocksPlatform::sanitizeArray($scope['mount_ids'] ?? [], 'int'));
			$tool_ids = array_merge($tool_ids, DevblocksPlatform::sanitizeArray($scope['tool_ids'] ?? [], 'int'));
			
			if(($automation_id = intval($scope['automation_id'] ?? 0)))
				$automation_ids[] = $automation_id;
		}
		
		$refs = [
			'filesystems' => [],
			'tools' => [],
			'automations' => [],
		];
		
		foreach(DAO_AgentFilesystem::getIds(array_unique(array_filter($mount_ids))) as $filesystem)
			$refs['filesystems'][$filesystem->id] = $filesystem->name;
		
		foreach(DAO_AgentTool::getIds(array_unique(array_filter($tool_ids))) as $tool)
			$refs['tools'][$tool->id] = $tool->name;
		
		foreach(DAO_Automation::getIds(array_unique($automation_ids)) as $automation)
			$refs['automations'][$automation->id] = $automation->name;
		
		return $refs;
	}
	
	// Impostor mode
	
	private function _profileAction_su() {
		$active_worker = CerberusApplication::getActiveWorker();
		$visit = CerberusApplication::getVisit();
		
		if('POST' != DevblocksPlatform::getHttpMethod())
			DevblocksPlatform::dieWithHttpError(null, 405);
		
		$worker_id = DevblocksPlatform::importGPC($_POST['worker_id'] ?? null, 'string');
		
		if(!$active_worker->is_superuser)
			DevblocksPlatform::dieWithHttpError(null, 403);
		
		if($active_worker->id == $worker_id)
			DevblocksPlatform::dieWithHttpError(null, 403);
		
		if(null != ($switch_worker = DAO_Worker::get($worker_id))) {
			// Deny impersonating other admins
			if($switch_worker->is_superuser)
				DevblocksPlatform::dieWithHttpError(null, 403);
			
			/*
			 * Log activity (worker.impersonated)
			 */
			$ip_address = DevblocksPlatform::getClientIp() ?: 'an unknown IP';
			
			$entry = [
				//{{actor}} impersonated {{target}} from {{ip}}
				'variables' => [
					'ip' => $ip_address,
				],
			];
			CerberusContexts::logActivity('worker.impersonated', CerberusContexts::CONTEXT_WORKER, $worker_id, $entry);
			
			// Imposter
			if($visit->isImposter() && $imposter = $visit->getImposter()) {
				if($worker_id == $imposter->id) {
					$visit->setImposter(null);
				}
			} else if(!$visit->isImposter()) {
				$visit->setImposter($active_worker);
			}
			
			$visit->setWorker($switch_worker);
		}
	}
	
	private function _profileAction_suRevert() {
		if('POST' != DevblocksPlatform::getHttpMethod())
			DevblocksPlatform::dieWithHttpError(null, 405);
		
		$visit = CerberusApplication::getVisit();
		
		if($visit->isImposter()) {
			if(null != ($imposter = $visit->getImposter())) {
				// (ACL) Only switch back to an admin who is still active
				if(
					!($imposter = DAO_Worker::get($imposter->id))
					|| $imposter->is_disabled
					|| !$imposter->is_superuser
				) {
					DevblocksPlatform::services()->session()->clear();
					DevblocksPlatform::dieWithHttpError(null, 403);
				}
				
				$visit->setWorker($imposter);
				$visit->setImposter(null);
			}
		}
	}
	
	private function _profileAction_themeToggle() {
		if('POST' != DevblocksPlatform::getHttpMethod())
			DevblocksPlatform::dieWithHttpError(null, 405);
		
		if(null == ($active_worker = CerberusApplication::getActiveWorker()))
			return;
		
		$dark_mode = intval(DAO_WorkerPref::get($active_worker->id,'dark_mode',0));
		
		DAO_WorkerPref::set($active_worker->id, 'dark_mode', $dark_mode ? 0 : 1);
	}
	
	private function _profileAction_showBulkPopup() {
		$active_worker = CerberusApplication::getActiveWorker();
		
		$id_csv = DevblocksPlatform::importGPC($_REQUEST['ids'] ?? null);
		$view_id = DevblocksPlatform::importGPC($_REQUEST['view_id'] ?? null);
		
		// Permissions
		if(!$active_worker || !$active_worker->is_superuser)
			DevblocksPlatform::dieWithHttpError(null, 403);
		
		if(!$active_worker->hasPriv(sprintf('contexts.%s.update.bulk', Context_Worker::ID)))
			DevblocksPlatform::dieWithHttpError(null, 403);
		
		$tpl = DevblocksPlatform::services()->template();
		$tpl->assign('view_id', $view_id);

		if(!empty($id_csv)) {
			$ids = DevblocksPlatform::parseCsvString($id_csv);
			$tpl->assign('ids', implode(',', $ids));
		}
		
		// Custom Fields
		$custom_fields = DAO_CustomField::getByContext(CerberusContexts::CONTEXT_WORKER, false);
		$tpl->assign('custom_fields', $custom_fields);
		
		// Languages
		$translate = DevblocksPlatform::getTranslationService();
		$locales = $translate->getLocaleStrings();
		$tpl->assign('languages', $locales);
		
		// Timezones
		$date = DevblocksPlatform::services()->date();
		$tpl->assign('timezones', $date->getTimezones());
		
		// Broadcast
		
		if(false == ($context_ext = Extension_DevblocksContext::get(CerberusContexts::CONTEXT_WORKER)))
			return [];
		
		/* @var $context_ext IDevblocksContextBroadcast */
			
		// Recipient fields
		$recipient_fields = $context_ext->broadcastRecipientFieldsGet();
		$tpl->assign('broadcast_recipient_fields', $recipient_fields);
		
		// Placeholders
		$token_values = $context_ext->broadcastPlaceholdersGet();
		@$token_labels = $token_values['_labels'] ?: [];
		
		$placeholders = Extension_DevblocksContext::getPlaceholderTree($token_labels);
		$tpl->assign('placeholders', $placeholders);
		
		$groups = DAO_Group::getAll();
		$tpl->assign('groups', $groups);
		
		$buckets = DAO_Bucket::getAll();
		$tpl->assign('buckets', $buckets);
		
		$html_templates = DAO_MailHtmlTemplate::getAll();
		$tpl->assign('html_templates', $html_templates);
		
		$tpl->assign('bulk_automations', \Cerb\Records\BulkUpdate::getMenuItems(
			CerberusContexts::CONTEXT_WORKER,
			$view_id,
			'',
			$active_worker
		));

		$tpl->display('devblocks:cerberusweb.core::workers/bulk.tpl');
		return true;
	}
	
	private function _profileAction_startBulkUpdateJson() {
		$active_worker = CerberusApplication::getActiveWorker();
		
		if('POST' != DevblocksPlatform::getHttpMethod())
			DevblocksPlatform::dieWithHttpError(null, 405);
		
		// Permissions
		if(!$active_worker || !$active_worker->is_superuser)
			DevblocksPlatform::dieWithHttpError(null, 403);
		
		if(!$active_worker->hasPriv(sprintf('contexts.%s.update.bulk', Context_Worker::ID)))
			DevblocksPlatform::dieWithHttpError(null, 403);
		
		// Filter: whole list or check
		$filter = DevblocksPlatform::importGPC($_POST['filter'] ?? null, 'string','');
		$ids = [];
		
		// View
		$view_id = DevblocksPlatform::importGPC($_POST['view_id'] ?? null, 'string');
		
		if(!($view = C4_AbstractViewLoader::getView($view_id)))
			DevblocksPlatform::dieWithHttpError(null, 404);
		
		$view->setAutoPersist(false);
		
		// Worker fields
		$is_disabled = trim(DevblocksPlatform::importGPC($_POST['is_disabled'] ?? null,'string',''));
		$is_password_disabled = trim(DevblocksPlatform::importGPC($_POST['is_password_disabled'] ?? null,'string',''));
		$is_mfa_required = trim(DevblocksPlatform::importGPC($_POST['is_mfa_required'] ?? null,'string',''));
		$title = trim(DevblocksPlatform::importGPC($_POST['title'] ?? null,'string',''));
		$location = trim(DevblocksPlatform::importGPC($_POST['location'] ?? null,'string',''));
		$gender = trim(DevblocksPlatform::importGPC($_POST['gender'] ?? null,'string',''));
		$language = trim(DevblocksPlatform::importGPC($_POST['language'] ?? null,'string',''));
		$timezone = trim(DevblocksPlatform::importGPC($_POST['timezone'] ?? null,'string',''));

		$do = [];
		
		// Do: Disabled
		if(0 != strlen($is_disabled))
			$do['is_disabled'] = $is_disabled;
		
		// Do: Password Disabled
		if(0 != strlen($is_password_disabled))
			$do['is_password_disabled'] = $is_password_disabled;
		
		// Do: MFA Required
		if(0 != strlen($is_mfa_required))
			$do['is_mfa_required'] = $is_mfa_required;
			
		if(0 != strlen($title))
			$do['title'] = $title;
		
		if(0 != strlen($location))
			$do['location'] = $location;
		
		if(in_array($gender,['M','F','U'])) {
			if('U' == $gender)
				$gender = '';
			$do['gender'] = $gender;
		}
		
		if(0 != strlen($language))
			$do['language'] = $language;
			
		if(0 != strlen($timezone))
			$do['timezone'] = $timezone;
			
		// Do: Custom fields
		$do = DAO_CustomFieldValue::handleBulkPost($do);
		
		// Do: Automations
		$context = CerberusContexts::CONTEXT_WORKER;
		$error = null;
		if(false === ($do = \Cerb\Records\BulkUpdate::handleBulkPost($do, $context, $view, $active_worker, $error))) {
			DevblocksPlatform::services()->http()->setHeader('Content-Type', 'application/json; charset=utf-8');
			echo json_encode([
				'status' => false,
				'error' => $error ?: 'Aborted by automation',
			]);
			return;
		}
		
		// Broadcast: Compose
		if($active_worker->hasPriv('contexts.cerberusweb.contexts.worker.broadcast')) {
			$do_broadcast = DevblocksPlatform::importGPC($_POST['do_broadcast'] ?? null, 'string',null);
			$broadcast_group_id = DevblocksPlatform::importGPC($_POST['broadcast_group_id'] ?? null, 'integer',0);
			$broadcast_bucket_id = DevblocksPlatform::importGPC($_POST['broadcast_bucket_id'] ?? null, 'integer',0);
			$broadcast_to = DevblocksPlatform::importGPC($_POST['broadcast_to'] ?? null, 'array',[]);
			$broadcast_subject = DevblocksPlatform::importGPC($_POST['broadcast_subject'] ?? null, 'string',null);
			$broadcast_message = DevblocksPlatform::importGPC($_POST['broadcast_message'] ?? null, 'string',null);
			$broadcast_format = DevblocksPlatform::importGPC($_POST['broadcast_format'] ?? null, 'string',null);
			$broadcast_html_template_id = DevblocksPlatform::importGPC($_POST['broadcast_html_template_id'] ?? null, 'integer',0);
			$broadcast_is_queued = DevblocksPlatform::importGPC($_POST['broadcast_is_queued'] ?? null, 'integer',0);
			$broadcast_status_id = DevblocksPlatform::importGPC($_POST['broadcast_status_id'] ?? null, 'integer',0);
			$broadcast_file_ids = DevblocksPlatform::sanitizeArray(DevblocksPlatform::importGPC($_POST['broadcast_file_ids'] ?? null,'array',array()), 'integer', array('nonzero','unique'));
			
			if(0 != strlen($do_broadcast) && !empty($broadcast_subject) && !empty($broadcast_message)) {
				$do['broadcast'] = [
					'to' => $broadcast_to,
					'subject' => $broadcast_subject,
					'message' => $broadcast_message,
					'format' => $broadcast_format,
					'html_template_id' => $broadcast_html_template_id,
					'is_queued' => $broadcast_is_queued,
					'status_id' => $broadcast_status_id,
					'group_id' => $broadcast_group_id,
					'bucket_id' => $broadcast_bucket_id,
					'worker_id' => $active_worker->id,
					'file_ids' => $broadcast_file_ids,
				];
			}
		}
		
		switch($filter) {
			// Checked rows
			case 'checks':
				$ids_str = DevblocksPlatform::importGPC($_POST['ids'] ?? null, 'string');
				$ids = DevblocksPlatform::parseCsvString($ids_str);
				break;
				
			default:
				break;
		}
		
		// If we have specific IDs, add a filter for those too
		if(!empty($ids)) {
			$view->addParams([
				new DevblocksSearchCriteria(SearchFields_Worker::ID, 'in', $ids)
			], true);
		}
		
		// Enqueue a parallel bulk update job
		$queue_job = \Cerb\Records\BulkUpdate::createJob($view, $do, $active_worker->id ?? 0);
		
		DevblocksPlatform::services()->http()->setHeader('Content-Type', 'application/json; charset=utf-8');
		
		echo json_encode([
			'job_id' => $queue_job->id ?? 0,
		]);
		
		return;
	}
	
	private function _profileAction_viewExplore() {
		$view_id = DevblocksPlatform::importGPC($_POST['view_id'] ?? null, 'string', '');
		$explore_from = DevblocksPlatform::importGPC($_POST['explore_from'] ?? null, 'int', 0);
		
		$http_response = Cerb_ORMHelper::generateRecordExploreSet($view_id, $explore_from);
		DevblocksPlatform::redirect($http_response);
	}
}