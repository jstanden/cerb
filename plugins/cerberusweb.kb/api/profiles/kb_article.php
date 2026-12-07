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

class PageSection_ProfilesKbArticle extends Extension_PageSection {
	function render() {
		$request = DevblocksPlatform::getHttpRequest();
		$stack = $request->path;
		@array_shift($stack); // profiles
		@array_shift($stack); // article
		@$context_id = intval(array_shift($stack));
		
		$context = CerberusContexts::CONTEXT_KB_ARTICLE;
		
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
				case 'preview':
					return $this->_profileAction_preview();
				case 'getEditorHtmlPreview':
					return $this->_profileAction_getEditorHtmlPreview();
				case 'getEditorParsedownPreview':
					return $this->_profileAction_getEditorParsedownPreview();
				case 'viewExplore':
					return $this->_profileAction_viewExplore();
			}
		}
		return false;
	}
	
	private function _profileAction_savePeekJson() {
		$view_id = DevblocksPlatform::importGPC($_POST['view_id'] ?? null, 'string', '');
		
		$id = DevblocksPlatform::importGPC($_POST['id'] ?? null, 'integer', 0);
		$do_delete = DevblocksPlatform::importGPC($_POST['do_delete'] ?? null, 'string', '');
		
		$active_worker = CerberusApplication::getActiveWorker();
		
		if('POST' != DevblocksPlatform::getHttpMethod())
			DevblocksPlatform::dieWithHttpError(null, 405);
		
		DevblocksPlatform::services()->http()->setHeader('Content-Type', 'application/json; charset=utf-8');
		
		try {
			if(!empty($id) && !empty($do_delete)) { // Delete
				if(!$active_worker->hasPriv(sprintf("contexts.%s.delete", CerberusContexts::CONTEXT_KB_ARTICLE)))
					throw new Exception_DevblocksAjaxValidationError(DevblocksPlatform::translate('error.core.no_acl.delete'));
				
				if(false == ($model = DAO_KbArticle::get($id)))
					throw new Exception_DevblocksAjaxValidationError(DevblocksPlatform::translate('error.core.record.not_found'));
				
				if(!Context_KbArticle::isDeletableByActor($model, $active_worker))
					throw new Exception_DevblocksAjaxValidationError(DevblocksPlatform::translate('error.core.no_acl.delete'));
				
				CerberusContexts::logActivityRecordDelete(CerberusContexts::CONTEXT_KB_ARTICLE, $model->id, $model->title);
				
				DAO_KbArticle::delete($id);
				
				echo json_encode(array(
					'status' => true,
					'id' => $id,
					'view_id' => $view_id,
				));
				return;
				
			} else {
				$title = DevblocksPlatform::importGPC($_POST['title'] ?? null, 'string', '');
				$category_ids = DevblocksPlatform::importGPC($_POST['category_ids'] ?? null, 'array', []);
				$content = DevblocksPlatform::importGPC($_POST['content'] ?? null, 'string');
				$format = DevblocksPlatform::importGPC($_POST['format'] ?? null, 'integer',0);
				$file_ids = DevblocksPlatform::importGPC($_POST['file_ids'] ?? null, 'array', array());
				
				if(empty($id)) { // New
					$fields = array(
						DAO_KbArticle::CONTENT => $content,
						DAO_KbArticle::FORMAT => $format,
						DAO_KbArticle::TITLE => $title,
						DAO_KbArticle::UPDATED => time(),
					);
					
					if(!DAO_KbArticle::validate($fields, $error))
						throw new Exception_DevblocksAjaxValidationError($error);
					
					if(!DAO_KbArticle::onBeforeUpdateByActor($active_worker, $fields, null, $error))
						throw new Exception_DevblocksAjaxValidationError($error);
					
					$id = DAO_KbArticle::create($fields);
					DAO_KbArticle::onUpdateByActor($active_worker, $fields, $id);
					
					if(!empty($view_id) && !empty($id))
						C4_AbstractView::setMarqueeContextCreated($view_id, CerberusContexts::CONTEXT_KB_ARTICLE, $id);
					
				} else { // Edit
					$fields = array(
						DAO_KbArticle::CONTENT => $content,
						DAO_KbArticle::FORMAT => $format,
						DAO_KbArticle::TITLE => $title,
						DAO_KbArticle::UPDATED => time(),
					);
					
					if(!DAO_KbArticle::validate($fields, $error, $id))
						throw new Exception_DevblocksAjaxValidationError($error);
					
					if(!DAO_KbArticle::onBeforeUpdateByActor($active_worker, $fields, $id, $error))
						throw new Exception_DevblocksAjaxValidationError($error);
					
					DAO_KbArticle::update($id, $fields);
					DAO_KbArticle::onUpdateByActor($active_worker, $fields, $id);
				}
				
				// Categories
				DAO_KbArticle::setCategories($id, $category_ids, true);
				
				// Files
				if(is_array($file_ids))
					DAO_Attachment::setLinksByActor(CerberusContexts::CONTEXT_KB_ARTICLE, $id, $file_ids, $active_worker);
				
				// Custom field saves
				$field_ids = DevblocksPlatform::importGPC($_POST['field_ids'] ?? null, 'array', []);
				if(!DAO_CustomFieldValue::handleFormPost(CerberusContexts::CONTEXT_KB_ARTICLE, $id, $field_ids, $error))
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
	
	private function _profileAction_preview() {
		if('POST' != DevblocksPlatform::getHttpMethod())
			DevblocksPlatform::dieWithHttpError(null, 405);
		
		$tpl = DevblocksPlatform::services()->template();
		$tpl_builder = DevblocksPlatform::services()->templateBuilder();
		
		$content = DevblocksPlatform::importGPC($_POST['content'] ?? null, 'string');
		
		$output = $tpl_builder->build($content, []);
		$output = DevblocksPlatform::parseMarkdown($output);
		
		$filter = new Cerb_HTMLPurifier_URIFilter_Email(true);
		$output = DevblocksPlatform::purifyHTML($output, true, true, [$filter]);
		
		$tpl->assign('content', $output);
		
		$tpl->assign('css_class', 'cerb-kb-article-content');
		
		$tpl->display('devblocks:cerberusweb.core::internal/editors/preview_popup.tpl');
	}
	
	private function _profileAction_viewExplore() {
		$view_id = DevblocksPlatform::importGPC($_POST['view_id'] ?? null, 'string', '');
		$explore_from = DevblocksPlatform::importGPC($_POST['explore_from'] ?? null, 'int', 0);
		
		$http_response = Cerb_ORMHelper::generateRecordExploreSet($view_id, $explore_from);
		DevblocksPlatform::redirect($http_response);
	}
	
	private function _profileAction_showBulkPopup() {
		$tpl = DevblocksPlatform::services()->template();
		$active_worker = CerberusApplication::getActiveWorker();
		
		if(!$active_worker->hasPriv(sprintf('contexts.%s.update.bulk', Context_KbArticle::ID)))
			DevblocksPlatform::dieWithHttpError(null, 403);
		
		$id_csv = DevblocksPlatform::importGPC($_REQUEST['ids'] ?? null, 'string', '');
		$view_id = DevblocksPlatform::importGPC($_REQUEST['view_id'] ?? null, 'string', '');
		
		$tpl->assign('view_id', $view_id);
		
		if(!empty($id_csv)) {
			$ids = DevblocksPlatform::parseCsvString($id_csv);
			$tpl->assign('ids', implode(',', $ids));
		}
		
		// Custom Fields
		$custom_fields = DAO_CustomField::getByContext(CerberusContexts::CONTEXT_KB_ARTICLE, false);
		$tpl->assign('custom_fields', $custom_fields);
		
		$tpl->assign('bulk_automations', \Cerb\Records\BulkUpdate::getMenuItems(
			Context_KbArticle::ID,
			$view_id,
			'',
			$active_worker
		));
		
		$tpl->display('devblocks:cerberusweb.kb::kb/article/bulk.tpl');
	}
	
	private function _profileAction_startBulkUpdateJson() {
		$active_worker = CerberusApplication::getActiveWorker();
		
		if('POST' != DevblocksPlatform::getHttpMethod())
			DevblocksPlatform::dieWithHttpError(null, 405);
		
		if(!$active_worker->hasPriv(sprintf('contexts.%s.update.bulk', Context_KbArticle::ID)))
			DevblocksPlatform::dieWithHttpError(null, 403);
		
		$context = Context_KbArticle::ID;
		
		// Filter: whole list or check
		$filter = DevblocksPlatform::importGPC($_POST['filter'] ?? null, 'string','');
		$ids = [];
		
		// View
		$view_id = DevblocksPlatform::importGPC($_POST['view_id'] ?? null, 'string');
		
		if(!($view = C4_AbstractViewLoader::getView($view_id)))
			DevblocksPlatform::dieWithHttpError(null, 404);
		
		$view->setAutoPersist(false);
		
		// Scheduled behavior
		$behavior_id = DevblocksPlatform::importGPC($_POST['behavior_id'] ?? null, 'string','');
		$behavior_when = DevblocksPlatform::importGPC($_POST['behavior_when'] ?? null, 'string','');
		$behavior_params = DevblocksPlatform::importGPC($_POST['behavior_params'] ?? null, 'array', []);
		
		$do = [];

		// Watchers
		$actions = DevblocksPlatform::importGPC($_POST['actions'] ?? null, 'array', []);
		$params = DevblocksPlatform::importGPC($_POST['params'] ?? null, 'array', []);
		
		foreach($actions as $action) {
			switch($action) {
				case 'watchers_add':
				case 'watchers_remove':
					if(!isset($params[$action]))
						break;
					
					if(!isset($do['watchers']))
						$do['watchers'] = [];
					
					$do['watchers'][substr($action, 9)] = $params[$action];
					break;
			}
		}
		
		// Comment
		if($active_worker->hasPriv(sprintf('contexts.%s.comment', $context))) {
			$comment_enabled = DevblocksPlatform::importGPC($_POST['comment_enabled'] ?? null, 'bit', 0);
			$comment_text = DevblocksPlatform::importGPC($_POST['comment'] ?? null, 'string', '');
			
			if($comment_enabled && '' !== $comment_text) {
				$do['comment'] = [
					'message' => $comment_text,
					'is_markdown' => DevblocksPlatform::importGPC($_POST['comment_is_markdown'] ?? null, 'bit', 0),
					'file_ids' => DevblocksPlatform::sanitizeArray(DevblocksPlatform::importGPC($_POST['comment_file_ids'] ?? null, 'array', []), 'integer', ['nonzero','unique']),
				];
			}
		}
		
		// Do: Custom fields
		$do = DAO_CustomFieldValue::handleBulkPost($do);

		// Do: Automations
		$error = null;
		if(false === ($do = \Cerb\Records\BulkUpdate::handleBulkPost($do, $context, $view, $active_worker, $error))) {
			DevblocksPlatform::services()->http()->setHeader('Content-Type', 'application/json; charset=utf-8');
			echo json_encode([
				'status' => false,
				'error' => $error ?: 'Aborted by automation',
			]);
			return;
		}

		// Do: Scheduled Behavior
		if(0 != strlen($behavior_id)) {
			$do['behavior'] = array(
				'id' => $behavior_id,
				'when' => $behavior_when,
				'params' => $behavior_params,
			);
		}
		
		switch($filter) {
			// Checked rows
			case 'checks':
				$ids_str = DevblocksPlatform::importGPC($_POST['ids'] ?? null, 'string');
				$ids = DevblocksPlatform::parseCsvString($ids_str);
				break;
				
			case 'sample':
				$sample_size = min(DevblocksPlatform::importGPC($_POST['filter_sample_size'] ?? 0,'integer',0),9999);
				$ids = $view->getDataSample($sample_size);
				break;
			default:
				break;
		}
		
		// If we have specific IDs, add a filter for those too
		if(!empty($ids)) {
			$view->addParams([
				new DevblocksSearchCriteria(SearchFields_KbArticle::ID, 'in', $ids)
			], true);
		}
		
		// Enqueue a parallel bulk update job
		$queue_job = \Cerb\Records\BulkUpdate::createJob($view, $do, $active_worker->id ?? 0);
		
		DevblocksPlatform::services()->http()->setHeader('Content-Type', 'application/json; charset=utf-8');
		
		echo json_encode([
			'job_id' => $queue_job->id ?? 0,
		]);
	}
	
	private function _profileAction_getEditorHtmlPreview() {
		$data = DevblocksPlatform::importGPC($_REQUEST['data'] ?? null, 'string', '');

		$model = new Model_KbArticle();
		$model->setContent($data);
		$model->format = Model_KbArticle::FORMAT_HTML;
		
		echo $model->getContentProtected();
	}
	
	private function _profileAction_getEditorParsedownPreview() {
		$data = DevblocksPlatform::importGPC($_REQUEST['data'] ?? null, 'string', '');
		
		$model = new Model_KbArticle();
		$model->setContent($data);
		$model->format = Model_KbArticle::FORMAT_MARKDOWN;
		
		echo $model->getContentProtected();
	}
};