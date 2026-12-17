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

class PageSection_ProfilesSnippet extends Extension_PageSection {
	function render() {
		$response = DevblocksPlatform::getHttpResponse();
		$stack = $response->path;
		@array_shift($stack); // profiles
		@array_shift($stack); // snippet 
		@$context_id = intval(array_shift($stack)); // 123

		$context = CerberusContexts::CONTEXT_SNIPPET;
		
		Page_Profiles::renderProfile($context, $context_id, $stack);
	}
	
	function handleActionForPage(string $action, ?string $scope=null) {
		if('profileAction' == $scope) {
			switch ($action) {
				case 'getPrompts':
					return $this->_profileAction_getPrompts();
				case 'getSnippetPlaceholders':
					return $this->_profileAction_getSnippetPlaceholders();
				case 'helpPopup':
					return $this->_profileAction_helpPopup();
				case 'paste':
					return $this->_profileAction_paste();
				case 'previewPrompts':
					return $this->_profileAction_previewPrompts();
				case 'renderPrompts':
					return $this->_profileAction_renderPrompts();
				case 'renderToolbar':
					return $this->_profileAction_renderToolbar();
				case 'showBulkPopup':
					return $this->_profileAction_showBulkPopup();
				case 'startBulkUpdateJson':
					return $this->_profileAction_startBulkUpdateJson();
				case 'savePeekJson':
					return $this->_profileAction_savePeekJson();
				case 'test':
					return $this->_profileAction_test();
				case 'viewExplore':
					return $this->_profileAction_viewExplore();
				case 'viewSparklinesJson':
					return $this->_profileAction_viewSparklinesJson();
			}
		}
		return false;
	}

	// Inline sparkline series (uses line) for the snippets worklist; loaded async so the list paints fast.
	// One metrics.timeseries query for the whole page (no N+1). Total uses across all workers.
	private function _profileAction_viewSparklinesJson() {
		$active_worker = CerberusApplication::getActiveWorker();

		DevblocksPlatform::services()->http()->setHeader('Content-Type', 'application/json; charset=utf-8');

		$ids = DevblocksPlatform::importGPC($_REQUEST['ids'] ?? [], 'array', []);
		$ids = array_filter(array_map('intval', $ids));

		$window = DevblocksPlatform::importGPC($_REQUEST['window'] ?? '1d', 'string', '1d');

		$row_series = [];

		// Each row: the snippet's total use count as a blue line, filtered to that snippet_id.
		if($active_worker && $ids) {
			foreach($ids as $id) {
				$row_series[$id] = [
					['metric' => 'cerb.snippet.uses', 'function' => 'count', 'type' => 'bar', 'label' => 'uses', 'color' => '#0088e6', 'query' => ['snippet_id' => $id], 'missing' => 'zero'],
				];
			}
		}

		$out = $row_series
			? DAO_MetricValue::getSparklines($row_series, $window, $active_worker->timezone ?: null)
			: [];

		// Cast so the response is always a JSON object ({} when empty), keyed by snippet id
		echo json_encode((object) $out);
	}

	private function _profileAction_viewExplore() {
		$view_id = DevblocksPlatform::importGPC($_POST['view_id'] ?? null, 'string', '');
		$explore_from = DevblocksPlatform::importGPC($_POST['explore_from'] ?? null, 'int', 0);
		
		$http_response = Cerb_ORMHelper::generateRecordExploreSet($view_id, $explore_from);
		DevblocksPlatform::redirect($http_response);
	}
	
	private function _profileAction_renderToolbar() {
		$tpl = DevblocksPlatform::services()->template();
		
		$context = DevblocksPlatform::importGPC($_REQUEST['context'] ?? null,'string','');
		$form_id = DevblocksPlatform::importGPC($_REQUEST['form_id'] ?? null, 'string','');
		
		$tpl->assign('context', $context);
		$tpl->assign('form_id', $form_id);
		
		if(!($context_ext = Extension_DevblocksContext::getByAlias($context)))
			return;
		
		$context = $context_ext->id;
		
		$labels = [];
		$null = [];
		
		CerberusContexts::getContext($context, null, $labels, $null, '', true, false);
		
		$placeholders = Extension_DevblocksContext::getPlaceholderTree($labels);
		$tpl->assign('placeholders', $placeholders);
		
		$tpl->display('devblocks:cerberusweb.core::internal/snippets/peek_toolbar.tpl');
	}
	
	private function _profileAction_helpPopup() {
		$tpl = DevblocksPlatform::services()->template();
		$tpl->display('devblocks:cerberusweb.core::internal/snippets/help_popup.tpl');
	}
	
	private function _profileAction_paste() {
		$tpl_builder = DevblocksPlatform::services()->templateBuilder();
		$active_worker = CerberusApplication::getActiveWorker();
		$metrics = DevblocksPlatform::services()->metrics();
		$db = DevblocksPlatform::services()->database();
		
		$id = DevblocksPlatform::importGPC($_POST['id'] ?? null, 'integer',0);
		$context_ids = DevblocksPlatform::importGPC($_POST['context_ids'] ?? null, 'array',[]);
		$context_id = 0;
		
		$token_labels = $token_values = [];
		
		if(!$id)
			DevblocksPlatform::dieWithHttpError(null, 404);
			
		if(!($snippet = DAO_Snippet::get($id)))
			DevblocksPlatform::dieWithHttpError(null, 404);

		if(!Context_Snippet::isReadableByActor($snippet, $active_worker))
			DevblocksPlatform::dieWithHttpError(null, 403);

		if(isset($context_ids[$snippet->context]))
			$context_id = intval($context_ids[$snippet->context]);
		
		// Make sure the worker is allowed to view this context+ID
		if($snippet->context && $context_id) {
			if(!CerberusContexts::isReadableByActor($snippet->context, $context_id, $active_worker))
				DevblocksPlatform::dieWithHttpError(null, 403);
			
			CerberusContexts::getContext($snippet->context, $context_id, $token_labels, $token_values);
		}
		
		// Build template
		if($snippet->context && $context_id) {
			@$output = $tpl_builder->build($snippet->content, $token_values);
			
		} else {
			$output = $snippet->content;
		}
		
		// Metrics
		$db->ExecuteMaster(sprintf("UPDATE snippet SET total_uses = total_uses + 1 WHERE id = %d", $snippet->id));
		$metrics->increment('cerb.snippet.uses', 1, ['snippet_id' => $snippet->id, 'worker_id' => $active_worker->id]);
		
		DevblocksPlatform::services()->http()->setHeader('Content-Type', 'application/json; charset=utf-8');
		
		echo json_encode(array(
			'id' => $id,
			'context_id' => $context_id,
			'has_prompts' => !empty($snippet->prompts_kata),
			'text' => $output,
		));
	}
	
	private function _profileAction_getPrompts() {
		$active_worker = CerberusApplication::getActiveWorker();
		
		$id = DevblocksPlatform::importGPC($_REQUEST['id'] ?? null, 'integer',0);
		$context_id = DevblocksPlatform::importGPC($_REQUEST['context_id'] ?? null, 'integer',0);
		
		if(!$id)
			DevblocksPlatform::dieWithHttpError(null, 404);
			
		if(!($snippet = DAO_Snippet:: get($id)))
			DevblocksPlatform::dieWithHttpError(null, 404);
		
		if(!Context_Snippet::isReadableByActor($snippet, $active_worker))
			DevblocksPlatform::dieWithHttpError(null, 403);
		
		$tpl = DevblocksPlatform::services()->template();
		
		$tpl->assign('snippet', $snippet);
		$tpl->assign('context_id', $context_id);
		$tpl->display('devblocks:cerberusweb.core::internal/snippets/paste_placeholders.tpl');
	}
	
	private function _profileAction_renderPrompts() {
		$tpl = DevblocksPlatform::services()->template();

		if('POST' != DevblocksPlatform::getHttpMethod())
			DevblocksPlatform::dieWithHttpError(null, 405);
		
		$prompts_kata = DevblocksPlatform::importGPC($_POST['prompts_kata'] ?? null, 'string','');
		
		$snippet = new Model_Snippet();
		$snippet->prompts_kata = $prompts_kata;

		$prompts = $snippet->getPrompts();
		
		$tpl->assign('prompts', $prompts);
		$tpl->display('devblocks:cerberusweb.core::internal/snippets/preview_prompts.tpl');
	}
	
	private function _profileAction_previewPrompts() {
		$active_worker = CerberusApplication::getActiveWorker();
		$tpl = DevblocksPlatform::services()->template();
		
		if('POST' != DevblocksPlatform::getHttpMethod())
			DevblocksPlatform::dieWithHttpError(null, 405);
		
		$id = DevblocksPlatform::importGPC($_POST['id'] ?? null, 'integer',0);
		$context_id = DevblocksPlatform::importGPC($_POST['context_id'] ?? null, 'integer',0);
		$prompt_values = DevblocksPlatform::importGPC($_POST['prompts'] ?? null, 'array', []);
		
		if(!$id)
			DevblocksPlatform::dieWithHttpError(null, 404);
			
		if(!($snippet = DAO_Snippet:: get($id)))
			DevblocksPlatform::dieWithHttpError(null, 404);
		
		if(!Context_Snippet::isReadableByActor($snippet, $active_worker))
			DevblocksPlatform::dieWithHttpError(null, 403);
		
		$tpl_builder = DevblocksPlatform::services()->templateBuilder();
		
		$text = $snippet->content;
		
		$labels = $values = [];
		
		if($context_id) {
			// Make sure the worker is allowed to view this context+ID
			if(!CerberusContexts::isReadableByActor($snippet->context, $context_id, $active_worker))
				DevblocksPlatform::dieWithHttpError(null, 403);

			CerberusContexts::getContext($snippet->context, $context_id, $labels, $values);
		}

		$prompts = $snippet->getPrompts();

		foreach($prompts as $prompt) {
			@$prompt_value = $prompt_values[$prompt['name']];

			switch($prompt['type']) {
				case 'checkbox':
					$values[$prompt['name']] = $prompt_value ? true : false;
					break;
					
				case 'picklist':
				case 'text':
					$values[$prompt['name']] = $prompt_value;
					break;
			}
		}
		
		// (ACL) Only records the worker can read
		$values = CerberusContexts::filterDictionaryRecordsByActorReadable($values, $active_worker);

		@$text = $tpl_builder->build($text, $values);
		$tpl->assign('text', $text);
		
		$tpl->display('devblocks:cerberusweb.core::internal/snippets/paste_placeholders_preview.tpl');
	}
	
	private function _profileAction_test() {
		if('POST' != DevblocksPlatform::getHttpMethod())
			DevblocksPlatform::dieWithHttpError(null, 405);
		
		$tpl_builder = DevblocksPlatform::services()->templateBuilder();
		$active_worker = CerberusApplication::getActiveWorker();
		
		$snippet_context = DevblocksPlatform::importGPC($_REQUEST['snippet_context'] ?? null, 'string','');
		$snippet_context_id = DevblocksPlatform::importGPC($_REQUEST['snippet_context_id'] ?? null, 'integer',0);
		$snippet_key_prefix = DevblocksPlatform::importGPC($_REQUEST['snippet_key_prefix'] ?? null, 'string','');
		$snippet_field = DevblocksPlatform::importGPC($_REQUEST['snippet_field'] ?? null, 'string','');
		
		$content = '';
		if(isset($_REQUEST[$snippet_field]))
			$content = DevblocksPlatform::importGPC($_REQUEST[$snippet_field]);
		
		$tpl = DevblocksPlatform::services()->template();
		
		$token_labels = $token_values = $merge_labels = $merge_values = [];
		
		if(!($ctx = Extension_DevblocksContext::getByAlias($snippet_context, true)))
			return;
		
		$snippet_context = $ctx->id;
		
		if($snippet_context_id) {
			// An explicit record must be readable by the worker
			if(!CerberusContexts::isReadableByActor($snippet_context, $snippet_context_id, $active_worker))
				DevblocksPlatform::dieWithHttpError(null, 403);
			
		} else if(method_exists($ctx, 'getRandom')) {
			// If no ID is given, try a few random records the worker can read
			for($attempt = 0; $attempt < 5; $attempt++) {
				if(!($random_id = $ctx->getRandom()))
					break;
				
				if(CerberusContexts::isReadableByActor($snippet_context, $random_id, $active_worker)) {
					$snippet_context_id = $random_id;
					break;
				}
			}
		}
		
		CerberusContexts::getContext($snippet_context, $snippet_context_id ?: null, $merge_labels, $merge_values);
		CerberusContexts::merge($snippet_key_prefix, '', $merge_labels, $merge_values, $token_labels, $token_values);
		
		// Add prompted placeholders to the valid tokens
		
		$placeholder_keys = DevblocksPlatform::importGPC($_REQUEST['placeholder_keys'] ?? null, 'array', array());
		$placeholder_defaults = DevblocksPlatform::importGPC($_REQUEST['placeholder_defaults'] ?? null, 'array', array());
		
		foreach($placeholder_keys as $idx => $v) {
			@$placeholder_default = $placeholder_defaults[$idx];
			$token_values[$v] =  (!empty($placeholder_default) ? $placeholder_default : ('{{' . $v . '}}'));
			$token_labels[$v] =  $token_values[$v];
		}
		
		// (ACL) Only records the worker can read
		$token_values = CerberusContexts::filterDictionaryRecordsByActorReadable($token_values, $active_worker);
		
		// Tester
		
		$success = false;
		$output = '';
		
		if(!empty($token_values)) {
			// Try to build the template
			if(false === (@$out = $tpl_builder->build($content, $token_values))) {
				// If we failed, show the compiler errors
				$errors = $tpl_builder->getErrors();
				$output = @array_shift($errors);
			} else {
				// If successful, return the parsed template
				$success = true;
				$output = $out;
			}
		}
		
		$tpl->assign('success', $success);
		$tpl->assign('output', $output);
		$tpl->display('devblocks:cerberusweb.core::internal/renderers/test_results.tpl');
	}
	
	private function _profileAction_showBulkPopup() {
		$active_worker = CerberusApplication::getActiveWorker();
		
		$ids = DevblocksPlatform::importGPC($_REQUEST['ids'] ?? null);
		$view_id = DevblocksPlatform::importGPC($_REQUEST['view_id'] ?? null);
		
		if(!$active_worker->hasPriv(sprintf("contexts.%s.update.bulk", CerberusContexts::CONTEXT_SNIPPET)))
			DevblocksPlatform::dieWithHttpError(null, 403);
		
		$tpl = DevblocksPlatform::services()->template();
		$tpl->assign('view_id', $view_id);
		
		if(!empty($ids)) {
			$id_list = DevblocksPlatform::parseCsvString($ids);
			$tpl->assign('ids', implode(',', $id_list));
		}
		
		$workers = DAO_Worker::getAllActive();
		$tpl->assign('workers', $workers);
		
		$roles = DAO_WorkerRole::getAll();
		$tpl->assign('roles', $roles);
		
		$groups = DAO_Group::getAll();
		$tpl->assign('groups', $groups);
		
		// Custom Fields
		$custom_fields = DAO_CustomField::getByContext(CerberusContexts::CONTEXT_SNIPPET, false);
		$tpl->assign('custom_fields', $custom_fields);
		
		$tpl->assign('bulk_automations', \Cerb\Records\BulkUpdate::getMenuItems(
			CerberusContexts::CONTEXT_SNIPPET,
			$view_id,
			'',
			$active_worker
		));

		$tpl->display('devblocks:cerberusweb.core::internal/snippets/bulk.tpl');
	}
	
	private function _profileAction_startBulkUpdateJson() {
		$active_worker = CerberusApplication::getActiveWorker();
		
		if('POST' != DevblocksPlatform::getHttpMethod())
			DevblocksPlatform::dieWithHttpError(null, 405);
		
		// Filter: whole list or check
		$filter = DevblocksPlatform::importGPC($_POST['filter'] ?? null, 'string','');
		$ids = [];
		
		// View
		$view_id = DevblocksPlatform::importGPC($_POST['view_id'] ?? null, 'string');
		
		if(!($view = C4_AbstractViewLoader::getView($view_id)))
			DevblocksPlatform::dieWithHttpError(null, 404);
		
		$view->setAutoPersist(false);
		
		// Snippet fields
		$owner = trim(DevblocksPlatform::importGPC($_POST['owner'] ?? null,'string',''));
		$status = trim(DevblocksPlatform::importGPC($_POST['status'] ?? null,'string'));
		
		$do = [];
		
		if(!$active_worker->hasPriv(sprintf("contexts.%s.update.bulk", CerberusContexts::CONTEXT_SNIPPET)))
			DevblocksPlatform::dieWithHttpError(null, 403);
		
		// Do: Owner (only administrators can bulk update owners)
		if(0 != strlen($owner) && $active_worker->is_superuser)
			$do['owner'] = $owner;
		
		// Do: Status (deleting requires the snippet delete privilege)
		if(0 != strlen($status)) {
			if('delete' == $status && !$active_worker->hasPriv(sprintf('contexts.%s.delete', CerberusContexts::CONTEXT_SNIPPET)))
				DevblocksPlatform::dieWithHttpError(null, 403);
			
			$do['status'] = $status;
		}
		
		// Do: Custom fields
		$do = DAO_CustomFieldValue::handleBulkPost($do);
		
		// Do: Automations
		$context = CerberusContexts::CONTEXT_SNIPPET;
		$error = null;
		if(false === ($do = \Cerb\Records\BulkUpdate::handleBulkPost($do, $context, $view, $active_worker, $error))) {
			DevblocksPlatform::services()->http()->setHeader('Content-Type', 'application/json; charset=utf-8');
			echo json_encode([
				'status' => false,
				'error' => $error ?: 'Aborted by automation',
			]);
			return;
		}
		
		switch($filter) {
			// Checked rows
			case 'checks':
				$ids_str = DevblocksPlatform::importGPC($_POST['ids'] ?? null, 'string');
				$ids = DevblocksPlatform::parseCsvString($ids_str);
				break;
			
			case 'sample':
				$sample_size = min(DevblocksPlatform::importGPC($_POST['filter_sample_size'] ?? null,'integer',0),9999);
				$ids = $view->getDataSample($sample_size);
				break;
			
			default:
				break;
		}
		
		// If we have specific IDs, add a filter for those too
		if(!empty($ids)) {
			$view->addParam(new DevblocksSearchCriteria(SearchFields_Snippet::ID, 'in', $ids));
		}
		
		// Enqueue a parallel bulk update job
		$queue_job = \Cerb\Records\BulkUpdate::createJob($view, $do, $active_worker->id ?? 0);
		
		DevblocksPlatform::services()->http()->setHeader('Content-Type', 'application/json; charset=utf-8');
		
		echo json_encode([
			'job_id' => $queue_job->id ?? 0,
		]);
	}
	
	private function _profileAction_savePeekJson() {
		$id = DevblocksPlatform::importGPC($_POST['id'] ?? null, 'integer',0);
		$title = DevblocksPlatform::importGPC($_POST['title'] ?? null, 'string','');
		$context = DevblocksPlatform::importGPC($_POST['context'] ?? null, 'string','');
		$content = DevblocksPlatform::importGPC($_POST['content'] ?? null, 'string','');
		$prompts_kata = DevblocksPlatform::importGPC($_POST['prompts_kata'] ?? null, 'string','');
		$do_delete = DevblocksPlatform::importGPC($_POST['do_delete'] ?? null, 'integer',0);

		$view_id = DevblocksPlatform::importGPC($_POST['view_id'] ?? null, 'string','');
		
		$active_worker = CerberusApplication::getActiveWorker();
		
		if('POST' != DevblocksPlatform::getHttpMethod())
			DevblocksPlatform::dieWithHttpError(null, 405);

		DevblocksPlatform::services()->http()->setHeader('Content-Type', 'application/json; charset=utf-8');
		
		try {
			if($do_delete) {
				if(!$active_worker->hasPriv(sprintf("contexts.%s.delete", CerberusContexts::CONTEXT_SNIPPET)))
					throw new Exception_DevblocksAjaxValidationError(DevblocksPlatform::translate('error.core.no_acl.delete'));
				
				if(false == ($model = DAO_Snippet::get($id)))
					throw new Exception_DevblocksAjaxValidationError(DevblocksPlatform::translate('error.core.record.not_found'));
				
				if(!Context_Snippet::isDeletableByActor($model, $active_worker))
					throw new Exception_DevblocksAjaxValidationError(DevblocksPlatform::translate('error.core.no_acl.delete'));
				
				CerberusContexts::logActivityRecordDelete(CerberusContexts::CONTEXT_SNIPPET, $model->id, $model->title);
				
				DAO_Snippet::delete($id);
				
				echo json_encode(array(
					'status' => true,
					'id' => $id,
					'view_id' => $view_id,
				));
				
			} else { // Create || Update
				list($owner_context, $owner_context_id) = array_pad(explode(':', DevblocksPlatform::importGPC($_POST['owner'] ?? null,'string','')), 2, null);
			
				switch($owner_context) {
					case CerberusContexts::CONTEXT_APPLICATION:
					case CerberusContexts::CONTEXT_ROLE:
					case CerberusContexts::CONTEXT_GROUP:
					case CerberusContexts::CONTEXT_BOT:
					case CerberusContexts::CONTEXT_WORKER:
						break;
						
					default:
						$owner_context = null;
						$owner_context_id = null;
						break;
				}

				$fields = array(
					DAO_Snippet::TITLE => $title,
					DAO_Snippet::CONTEXT => $context,
					DAO_Snippet::CONTENT => $content,
					DAO_Snippet::PROMPTS_KATA => $prompts_kata,
					DAO_Snippet::UPDATED_AT => time(),
					DAO_Snippet::OWNER_CONTEXT => $owner_context,
					DAO_Snippet::OWNER_CONTEXT_ID => $owner_context_id,
				);
				
				// Create / Update
				
				$error = null;
				
				if(empty($id)) {
					// Validate fields from DAO
					if(!DAO_Snippet::validate($fields, $error))
						throw new Exception_DevblocksAjaxValidationError($error);
					
					if(!DAO_Snippet::onBeforeUpdateByActor($active_worker, $fields, null, $error))
						throw new Exception_DevblocksAjaxValidationError($error);
					
					if(false == ($id = DAO_Snippet::create($fields)))
						throw new Exception_DevblocksAjaxValidationError('Failed to create the record.');
					
					DAO_Snippet::onUpdateByActor($active_worker, $fields, $id);
					
					// View marquee
					if(!empty($id) && !empty($view_id)) {
						C4_AbstractView::setMarqueeContextCreated($view_id, CerberusContexts::CONTEXT_SNIPPET, $id);
					}
					
				} else {
					// Validate fields from DAO
					if(!DAO_Snippet::validate($fields, $error, $id))
						throw new Exception_DevblocksAjaxValidationError($error);
					
					if(!DAO_Snippet::onBeforeUpdateByActor($active_worker, $fields, $id, $error))
						throw new Exception_DevblocksAjaxValidationError($error);
					
					if(null == ($snippet = DAO_Snippet::get($id)))
						throw new Exception_DevblocksAjaxValidationError('This record no longer exists.');
					
					DAO_Snippet::update($id, $fields);
					DAO_Snippet::onUpdateByActor($active_worker, $fields, $id);
				}
				
				// Custom field saves
				$field_ids = DevblocksPlatform::importGPC($_POST['field_ids'] ?? null, 'array', []);
				if(!DAO_CustomFieldValue::handleFormPost(CerberusContexts::CONTEXT_SNIPPET, $id, $field_ids, $error))
					throw new Exception_DevblocksAjaxValidationError($error);
			
				echo json_encode(array(
					'status' => true,
					'id' => $id,
					'label' => $title,
					'view_id' => $view_id,
				));
				return;
			}
		
		} catch (Exception_DevblocksAjaxValidationError $e) {
			echo json_encode(array(
				'status' => false,
				'error' => $e->getMessage(),
				'field' => $e->getFieldName(),
			));
			return;
			
		} catch (Exception $e) {
			echo json_encode(array(
				'status' => false,
				'error' => 'An error occurred.',
			));
			return;
			
		}
	}
	
	private function _profileAction_getSnippetPlaceholders() {
		$name_prefix = DevblocksPlatform::importGPC($_REQUEST['name_prefix'] ?? null, 'string', '');
		$id = DevblocksPlatform::importGPC($_REQUEST['id'] ?? null, 'integer', 0);
		
		$tpl = DevblocksPlatform::services()->template();
		
		$tpl->assign('namePrefix', $name_prefix);
		
		if(
			null != ($snippet = DAO_Snippet::get($id))
			&& Context_Snippet::isReadableByActor($snippet, CerberusApplication::getActiveWorker())
		)
			$tpl->assign('snippet', $snippet);
		
		$tpl->display('devblocks:cerb.behaviors.legacy::events/action_set_placeholder_using_snippet_params.tpl');
	}
}