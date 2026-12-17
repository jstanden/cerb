<?php /** @noinspection PhpUnused */

use Cerb\Records\FileImporter;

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

class PageSection_InternalWorklists extends Extension_PageSection {
	function render() {}
	
	public function handleActionForPage(string $action, ?string $scope=null) {
		if('internalAction' == $scope) {
			switch ($action) {
				case 'addFilter':
					return $this->_internalAction_addFilter();
				case 'broadcastTest':
					return $this->_internalAction_broadcastTest();
				case 'customize':
					return $this->_internalAction_customize();
				case 'saveCustomize':
					return $this->_internalAction_saveCustomize();
				case 'page':
					return $this->_internalAction_page();
				case 'refresh':
					return $this->_internalAction_refresh();
				case 'renderImportPopup':
					return $this->_internalAction_renderImportPopup();
				case 'renderImportMappingPopup':
					return $this->_internalAction_renderImportMappingPopup();
				case 'parseImportFile':
					return $this->_internalAction_parseImportFile();
				case 'importPreview':
					return $this->_internalAction_importPreview();
				case 'saveImport':
					return $this->_internalAction_saveImport();
				case 'renderExport':
					return $this->_internalAction_renderExport();
				case 'saveExport':
					return $this->_internalAction_saveExport();
				case 'serializeView':
					return $this->_internalAction_serializeView();
				case 'showQuickSearchPopup':
					return $this->_internalAction_showQuickSearchPopup();
				case 'sort':
					return $this->_internalAction_sort();
				case 'subtotal':
					return $this->_internalAction_subtotal();
			}
		}
		return false;
	}
	
	// These three render a worklist in place. An unknown view id used to return an empty 200, which the
	// client can't tell from "the worklist rendered as nothing" -- it replaced the container with the empty
	// body and the list silently vanished. Fail with a 404 so the failure is reported instead.
	private function _internalAction_refresh() {
		$id = DevblocksPlatform::importGPC($_REQUEST['id'] ?? null);
		
		if(null == ($view = C4_AbstractViewLoader::getView($id)))
			DevblocksPlatform::dieWithHttpError(null, 404);
		
		$view->render();
	}
	
	private function _internalAction_sort() {
		$id = DevblocksPlatform::importGPC($_REQUEST['id'] ?? null);
		$sortBy = DevblocksPlatform::importGPC($_REQUEST['sortBy'] ?? null);
		
		if(null == ($view = C4_AbstractViewLoader::getView($id)))
			DevblocksPlatform::dieWithHttpError(null, 404);
		
		$view->doSortBy($sortBy);
		$view->render();
	}
	
	private function _internalAction_page() {
		$id = DevblocksPlatform::importGPC($_REQUEST['id'] ?? null);
		$page = DevblocksPlatform::importGPC(DevblocksPlatform::importGPC($_REQUEST['page'] ?? null));
		
		if(null == ($view = C4_AbstractViewLoader::getView($id)))
			DevblocksPlatform::dieWithHttpError(null, 404);
		
		$view->doPage($page);
		$view->render();
	}
	
	private function _viewRenderInlineFilters($view, $is_custom=false, $add_mode=null) {
		$tpl = DevblocksPlatform::services()->template();
		$tpl->assign('view', $view);
		$tpl->assign('add_mode', $add_mode);
		
		if($is_custom)
			$tpl->assign('is_custom', true);
		
		$tpl->display('devblocks:cerberusweb.core::internal/views/customize_view_criteria.tpl');
	}
	
	private function _internalAction_addFilter() {
		if('POST' != DevblocksPlatform::getHttpMethod())
			DevblocksPlatform::dieWithHttpError(null, 405);
		
		$id = DevblocksPlatform::importGPC($_POST['id'] ?? null);
		$is_custom = DevblocksPlatform::importGPC($_POST['is_custom'] ?? null, 'integer',0);
		
		$add_mode = DevblocksPlatform::importGPC($_POST['add_mode'] ?? null, 'string', null);
		$query = DevblocksPlatform::importGPC($_POST['query'] ?? null, 'string', null);
		
		$field = DevblocksPlatform::importGPC($_POST['field'] ?? null, 'string', null);
		$oper = DevblocksPlatform::importGPC($_POST['oper'] ?? null, 'string', null);
		$value = DevblocksPlatform::importGPC($_POST['value'] ?? null);
		$replace = DevblocksPlatform::importGPC($_POST['replace'] ?? null, 'string', '');
		$field_deletes = DevblocksPlatform::importGPC($_POST['field_deletes'] ?? null, 'array',[]);
		
		if(null == ($view = C4_AbstractViewLoader::getView($id)))
			return;
		
		if($is_custom && 0 != strcasecmp('cust_',substr($id,0,5)))
			$is_custom = 0;
		
		// If this is a custom worklist we want to swap the req+editable params
		if($is_custom) {
			$original_params = $view->getEditableParams();
			$view->addParams($view->getParamsRequired(), true);
		}
		
		// Nuke criteria
		if(is_array($field_deletes) && !empty($field_deletes)) {
			foreach($field_deletes as $field_delete) {
				$view->doRemoveCriteria($field_delete);
			}
		}
		
		// Remove the same param at the top level
		if($replace) {
			$view->removeParamByField($replace);
		}
		
		// Add
		switch($add_mode) {
			case 'query':
				$view->addParamsWithQuickSearch($query, false);
				break;
			
			default:
				if(!empty($field)) {
					if(!DevblocksSearchCriteria::isValidUntrustedCriteria($oper, $value))
						DevblocksPlatform::dieWithHttpError(null, 400);
					
					$view->doSetCriteria($field, $oper, $value);
				}
				break;
		}
		
		// If this is a custom worklist we want to swap the req+editable params back
		if($is_custom) {
			$view->addParamsRequired($view->getEditableParams(), true);
			$view->addParams($original_params, true);
		}
		
		// Reset the paging when adding a filter
		$view->renderPage = 0;
		
		$this->_viewRenderInlineFilters($view, $is_custom, $add_mode);
	}
	
	private function _internalAction_customize() {
		$active_worker = CerberusApplication::getActiveWorker();
		$tpl = DevblocksPlatform::services()->template();
		
		$id = DevblocksPlatform::importGPC($_REQUEST['id'] ?? null);
		
		$tpl->assign('id', $id);
		
		if(DevblocksPlatform::strStartsWith($id, ['profile_widget_', 'widget_'])) {
			$error_title = "Configure the widget";
			$tpl->assign('error_title', $error_title);
			
			$error_msg = "This worklist is configured in the widget.";
			$tpl->assign('error_message', $error_msg);
			
			$tpl->display('devblocks:cerberusweb.core::internal/views/view_error.tpl');
			return;
		}
		
		if(null == ($view = C4_AbstractViewLoader::getView($id)))
			return;
		
		// Columns

		$columns_available = $view->getColumnsAvailable();

		// Build CerbUI column metadata (label, group, icon, color) keyed by token, in Cerb's
		// natural column order (the picker keeps this order; it doesn't sort selected-first)

		$custom_fields = DAO_CustomField::getAll();
		$custom_fieldsets = DAO_CustomFieldset::getAll();

		$columns_meta = [];

		foreach($columns_available as $token => $col) {
			if(!$token || !$col->db_label)
				continue;

			$group = 'Standard fields';
			$eyebrow = ''; // tile eyebrow: only shown for real fieldsets
			$label = ucwords($col->db_label);
			$type = $col->type;

			// Custom fields: group by fieldset, use the bare field name as the label
			if(DevblocksPlatform::strStartsWith($token, 'cf_')) {
				$field_id = intval(substr($token, 3));

				if(isset($custom_fields[$field_id])) {
					$field = $custom_fields[$field_id];
					$label = $field->name;
					$type = $field->type;

					if($field->custom_fieldset_id && isset($custom_fieldsets[$field->custom_fieldset_id])) {
						$group = $custom_fieldsets[$field->custom_fieldset_id]->name;
						$eyebrow = $group;
					} else {
						$group = 'Custom fields';
					}
				}
			}

			[$icon, $color] = $this->_getColumnDisplayMeta($type);

			$columns_meta[$token] = [
				'token' => $token,
				'label' => $label,
				'group' => $group,
				'eyebrow' => $eyebrow,
				'icon' => $icon,
				'color' => $color,
			];
		}

		// Currently selected columns, in order (filtered to what's available)
		$selected_tokens = [];
		if(is_array($view->view_columns))
			foreach($view->view_columns as $token) {
				if(isset($columns_meta[$token]))
					$selected_tokens[] = $token;
			}

		// Default columns for "reset" come from a fresh instance of the view class
		$default_columns = $selected_tokens;
		try {
			$view_class = get_class($view);
			$default_view = new $view_class();

			if(is_array($default_view->view_columns)) {
				$default_columns = [];
				foreach($default_view->view_columns as $token) {
					if(isset($columns_meta[$token]))
						$default_columns[] = $token;
				}
			}
		} catch(Throwable) {
			// Fall back to the current selection
		}

		// Pre-encode as JSON here (custom field names are user-controlled) so it's safe to
		// emit raw into an inline <script> — HEX flags prevent a "</script>" breakout
		$json_flags = JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT;
		$tpl->assign('columns_meta_json', json_encode($columns_meta, $json_flags));
		$tpl->assign('selected_tokens_json', json_encode($selected_tokens, $json_flags));
		$tpl->assign('default_columns_json', json_encode($default_columns, $json_flags));
		
		// Custom worklists
		
		if($view->isCustom()) {
			try {
				$worklist_id = substr($view->id,5);
				
				if(!is_numeric($worklist_id))
					throw new Exception("Invalid worklist ID.");
				
				if(null == ($worklist = DAO_WorkspaceList::get($worklist_id)))
					throw new Exception("Can't load worklist.");
				
				if(null == ($workspace_tab = DAO_WorkspaceTab::get($worklist->workspace_tab_id)))
					throw new Exception("Can't load workspace tab.");
				
				if(null == ($workspace_page = DAO_WorkspacePage::get($workspace_tab->workspace_page_id)))
					throw new Exception("Can't load workspace page.");
				
				if(!Context_WorkspacePage::isWriteableByActor($workspace_page, $active_worker)) {
					$tpl->display('devblocks:cerberusweb.core::internal/workspaces/customize_no_acl.tpl');
					return;
				}
				
			} catch(Exception) {
				// [TODO] Logger
				return;
			}
		}
		
		$tpl->assign('view', $view);
		$tpl->display('devblocks:cerberusweb.core::internal/views/customize_view.tpl');
	}

	// Map a column's field type to a cerb-icon glyph + tag color for its tile. The mapping is shared with
	// the query-autocomplete field list, so it lives on C4_AbstractView.
	private function _getColumnDisplayMeta($type) : array {
		return C4_AbstractView::getColumnDisplayMeta($type);
	}

	private function _internalAction_broadcastTest() {
		$tpl = DevblocksPlatform::services()->template();
		$tpl_builder = DevblocksPlatform::services()->templateBuilder();
		$active_worker = CerberusApplication::getActiveWorker();
		
		if('POST' != DevblocksPlatform::getHttpMethod())
			DevblocksPlatform::dieWithHttpError(null, 405);
		
		$view_id = DevblocksPlatform::importGPC($_POST['view_id'] ?? null, 'string');
		
		if(!($view = C4_AbstractViewLoader::getView($view_id)))
			DevblocksPlatform::dieWithHttpError(null, 404);
		
		$view->setAutoPersist(false);
		
		$view_class = get_class($view);
		
		if(false == ($context_ext = Extension_DevblocksContext::getByViewClass($view_class, true)))
			return;
		
		/* @var $context_ext IDevblocksContextBroadcast */
		if(!($context_ext instanceof IDevblocksContextBroadcast)) {
			echo "ERROR: This record type does not support broadcasts.";
			return;
		}
		
		$search_class = $context_ext->getSearchClass();
		
		$broadcast_to = DevblocksPlatform::importGPC($_POST['broadcast_to'] ?? null, 'array',[]);
		$broadcast_subject = DevblocksPlatform::importGPC($_POST['broadcast_subject'] ?? null, 'string',null);
		$broadcast_message = DevblocksPlatform::importGPC($_POST['broadcast_message'] ?? null, 'string',null);
		$broadcast_format = DevblocksPlatform::importGPC($_POST['broadcast_format'] ?? null, 'string',null);
		$broadcast_html_template_id = DevblocksPlatform::importGPC($_POST['broadcast_html_template_id'] ?? null, 'integer',0);
		$broadcast_group_id = DevblocksPlatform::importGPC($_POST['broadcast_group_id'] ?? null, 'integer',0);
		$broadcast_bucket_id = DevblocksPlatform::importGPC($_POST['broadcast_bucket_id'] ?? null, 'integer',0);
		
		$filter = DevblocksPlatform::importGPC($_POST['filter'] ?? null, 'string','');
		$ids = DevblocksPlatform::importGPC($_POST['ids'] ?? null, 'string','');
		
		// Filter to checked
		if('checks' == $filter && !empty($ids)) {
			$view->addParam(new DevblocksSearchCriteria($search_class::ID, 'in', explode(',', $ids)));
		}
		
		$results = $view->getDataSample(1);
		
		if(empty($results)) {
			$success = false;
			$output = "ERROR: This worklist is empty.";
			
		} else {
			$dict = DevblocksDictionaryDelegate::instance([
				'_context' => $context_ext->id,
				'id' => current($results),
			]);
			
			$broadcast_email_id = 0;
			
			if($broadcast_to) {
				if (false == ($recipients = $context_ext->broadcastRecipientFieldsToEmails($broadcast_to, $dict))) {
					$broadcast_email_id = 0;
					
				} else {
					shuffle($recipients);
					
					if (false == ($email = DAO_Address::lookupAddress($recipients[0], true))) {
						$broadcast_email_id = 0;
					} else {
						$broadcast_email_id = $email->id;
					}
				}
			}
			
			// Load recipient placeholders
			$dict->broadcast_email__context = CerberusContexts::CONTEXT_ADDRESS;
			$dict->broadcast_email_id = $broadcast_email_id;
			$dict->broadcast_email_;
			
			// Templates
			
			if(!empty($broadcast_subject)) {
				$template = "Subject: $broadcast_subject\n\n$broadcast_message";
			} else {
				$template = "$broadcast_message";
			}
			
			$message_properties = [
				'worker_id' => $active_worker->id,
				'content' => $template,
				'content_format' => $broadcast_format,
				'group_id' => $broadcast_group_id ?: $dict->get('group_id', 0),
				'bucket_id' => $broadcast_bucket_id ?: $dict->get('bucket_id', 0),
				'html_template_id' => $broadcast_html_template_id,
			];
			
			CerberusMail::parseBroadcastHashCommands($message_properties);
			
			if(false === (@$out = $tpl_builder->build($message_properties['content'], $dict))) {
				// If we failed, show the compile errors
				$errors = $tpl_builder->getErrors();
				$success= false;
				$output = @array_shift($errors);
				
			} else {
				// If successful, return the parsed template
				$success = true;
				$output = $out;
				
				switch($broadcast_format) {
					case 'parsedown':
						// Markdown
						$output = DevblocksPlatform::parseMarkdown($output);
						
						// HTML Template
						
						$html_template = null;
						
						if($broadcast_html_template_id)
							$html_template = DAO_MailHtmlTemplate::get($broadcast_html_template_id);
						
						if(!$html_template && false != ($group = DAO_Group::get($broadcast_group_id)))
							$html_template = $group->getReplyHtmlTemplate(0);
						
						if($html_template) {
							$template_values = [
								'message_body' => $output,
								'group__context' => CerberusContexts::CONTEXT_GROUP,
								'group_id' => $message_properties['group_id'] ?? 0,
								'bucket__context' => CerberusContexts::CONTEXT_BUCKET,
								'bucket_id' => $message_properties['bucket_id'] ?? 0,
								'message_id_header' => sprintf("<%s@message.example>", sha1(random_bytes(32))),
							];
							
							@$output = $tpl_builder->build($html_template->content, $template_values);
						}
						
						// HTML Purify
						$filter = new Cerb_HTMLPurifier_URIFilter_Email(true);
						$output = DevblocksPlatform::purifyHTML($output, true, true, [$filter]);
						break;
					
					default:
						$output = nl2br(DevblocksPlatform::strEscapeHtml($output));
						break;
				}
			}
			
			if($success) {
				$tpl->assign('css_class', 'emailBodyHtmlLight');
				$tpl->assign('content', $output);
				$tpl->display('devblocks:cerberusweb.core::internal/editors/preview_popup.tpl');
				
			} else {
				echo $output;
			}
		}
	}
	
	private function _internalAction_renderExport() {
		$tpl = DevblocksPlatform::services()->template();
		$active_worker = CerberusApplication::getActiveWorker();
		
		$view_id = DevblocksPlatform::importGPC($_REQUEST['id'] ?? null);
		
		$tpl->assign('view_id', $view_id);
		
		if(null == ($view = C4_AbstractViewLoader::getView($view_id)))
			return false;
		
		$tpl->assign('view', $view);
		
		if(null == ($context_ext = Extension_DevblocksContext::getByViewClass(get_class($view), true)))
			return false;
		
		/* @var $context_ext Extension_DevblocksContext */
		
		// Check privs
		if(!$active_worker->hasPriv(sprintf("contexts.%s.export", $context_ext->id)))
			return false;
		
		// Check prefs
		
		$pref_key_prefix = sprintf("worklist.%s.",
			$context_ext->manifest->getParam('uri', $context_ext->id)
		);
		
		if(null == ($tokens = DAO_WorkerPref::getAsJson($active_worker->id, $pref_key_prefix . 'export_tokens'))) {
			$tokens = $context_ext->getCardProperties();
			
			// Push _label into the front of $tokens if not set
			if(!in_array('_label', $tokens))
				array_unshift($tokens, '_label');
		}
		
		// Template
		
		$tpl->assign('tokens', $tokens);
		
		$export_kata_default = <<< EOD
		# Enter worklist export KATA (use Ctrl+Space for autocompletion)
		column/id:
		
		column/_label:
		  label: Label
		  value@raw: {{_label|trim}}
		EOD;
		
		$export_kata = DAO_WorkerPref::get($active_worker->id, $pref_key_prefix . 'export_kata', $export_kata_default);
		
		$tpl->assign('export_kata', $export_kata);
		
		$labels = $values = [];
		CerberusContexts::getContext($context_ext->id, null, $labels, $values, '', true, false);
		$tpl->assign('labels', $labels);
		
		$placeholders = Extension_DevblocksContext::getPlaceholderTree($labels);
		$tpl->assign('placeholders', $placeholders);
		
		$tpl->display('devblocks:cerberusweb.core::internal/views/view_export.tpl');
	}
	
	private function _internalAction_saveExport() {
		$active_worker = CerberusApplication::getActiveWorker();
		$db = DevblocksPlatform::services()->database();

		DevblocksPlatform::services()->http()->setHeader('Content-Type', 'application/json; charset=utf-8');

		if('POST' != DevblocksPlatform::getHttpMethod())
			DevblocksPlatform::dieWithHttpError(null, 405);

		try {
			if(!$active_worker)
				throw new Exception_DevblocksAjaxError("Access denied.");

			$view_id = DevblocksPlatform::importGPC($_POST['view_id'] ?? null, 'string', '');
			$export_as = DevblocksPlatform::importGPC($_POST['export_as'] ?? null, 'string', 'csv');
			$export_mode = DevblocksPlatform::importGPC($_POST['export_mode'] ?? null, 'string', '');
			$tokens = DevblocksPlatform::importGPC($_POST['tokens'] ?? null, 'array', []);
			$format_timestamps = DevblocksPlatform::importGPC($_POST['format_timestamps'] ?? null, 'integer', 0);
			$export_kata = DevblocksPlatform::importGPC($_POST['export_kata'] ?? null, 'string', '');

			if(!in_array($export_as, ['csv', 'json', 'jsonl', 'xml']))
				throw new Exception_DevblocksAjaxError("Invalid export format.");

			if(null == ($view = C4_AbstractViewLoader::getView($view_id)))
				throw new Exception_DevblocksAjaxError("Invalid worklist.");

			if(null == ($context_ext = Extension_DevblocksContext::getByViewClass(get_class($view), true)))
				throw new Exception_DevblocksAjaxError("Invalid worklist record type.");

			if(!$active_worker->hasPriv(sprintf("contexts.%s.export", $context_ext->id)))
				throw new Exception_DevblocksAjaxError("Access denied.");

			// Persist the worker's export preferences (same as before)

			$pref_key_prefix = sprintf("worklist.%s.",
				$context_ext->manifest->getParam('uri', $context_ext->id)
			);

			if(!$export_mode) {
				DAO_WorkerPref::setAsJson($active_worker->id, $pref_key_prefix . 'export_tokens', $tokens);

			} else if('kata' == $export_mode) {
				$kata = DevblocksPlatform::services()->kata();

				if(!$kata->validate($export_kata, CerberusApplication::kataSchemas()->worklistExport(), $error))
					throw new Exception_DevblocksAjaxError("Export KATA Error: " . $error);

				DAO_WorkerPref::set($active_worker->id, $pref_key_prefix . 'export_kata', $export_kata);
			}

			if(!($queue = DAO_Queue::getByName('cerb.records.export')))
				throw new Exception_DevblocksAjaxError("Export queue is not configured.");

			if(!($dao_class = $context_ext->getDaoClass()))
				throw new Exception_DevblocksAjaxError("Record type does not support export.");

			if(!($search_class = $context_ext->getSearchClass()))
				throw new Exception_DevblocksAjaxError("Record type does not support export.");

			// Build the underlying search SQL from the worklist's params
			$query_parts = $dao_class::getSearchQueryComponents([], $view->getParams());

			if(empty($query_parts['primary_table']))
				throw new Exception_DevblocksAjaxError("Record type does not support batch export.");

			$primary_key = $search_class::getPrimaryKey();
			$batch_size = 100;

			// Count records up front so the queue job has a determinate total
			$count_sql = "SELECT COUNT(1) " . $query_parts['join'] . $query_parts['where'];
			$record_count = intval($db->GetOneReader($count_sql));

			if(!$record_count)
				throw new Exception_DevblocksAjaxError("This worklist has no records to export.");

			$file_name = 'export.' . $export_as;
			$mime_type = match($export_as) {
				'csv'   => 'text/csv',
				'json'  => 'application/json',
				'jsonl' => 'text/plain',
				'xml'   => 'text/xml',
			};

			$aliases = Extension_DevblocksContext::getAliasesForContext($context_ext->manifest);

			$queue_job = new Model_QueueJob();
			$queue_job->queue_id = $queue->id;
			$queue_job->name = sprintf('Export %s: %s',
				$aliases['plural'] ?? $aliases['uri'] ?? $context_ext->id,
				$file_name
			);
			$queue_job->status_id = QueueJobStatus::RUNNING->value;
			$queue_job->count_total = $record_count;
			$queue_job->worker_id = $active_worker->id;
			$queue_job->metadata = [
				'context'           => $context_ext->id,
				'view_id'           => $view_id,
				'query'             => $view->getParamsQuery(),
				'record_count'      => $record_count,
				'export_as'         => $export_as,
				'export_mode'       => $export_mode,
				'tokens'            => $tokens,
				'export_kata'       => $export_kata,
				'format_timestamps' => $format_timestamps,
				'file_name'         => $file_name,
				'mime_type'         => $mime_type,
			];
			$queue_job = DAO_QueueJob::createFromModel($queue_job);

			// Generate one queue_message per chunk in a single SQL statement.
			// The inner subquery dedupes IDs (joins may not be 1:1) and assigns each
			// record a chunk index by ROW_NUMBER to preserve the worklist's display order.
			$inner_select_sql =
				"SELECT " . $primary_key . " AS id " .
				$query_parts['join'] .
				$query_parts['where'] .
				" GROUP BY " . $primary_key
			;

			// The default 1024 bytes silently TRUNCATES the id list rather than erroring, and
			// `cardinality` is COUNT(id), so the job would report every record exported while the
			// chunk was missing rows. 100 ids fit until they reach 7 digits.
			$db->ExecuteMaster('SET SESSION group_concat_max_len = 1048576');

			$sql = sprintf(
				"INSERT INTO queue_message (uuid, queue_id, job_id, status_id, created_at, message, cardinality) ".
				"SELECT %s AS uuid, ".
				"%d AS queue_id, ".
				"%d AS job_id, ".
				"0 AS status_id, ".
				"UNIX_TIMESTAMP() AS created_at, ".
				"CONCAT('{\"chunk\":', batch, ',\"ids\":[', GROUP_CONCAT(id ORDER BY id), ']}') AS message, ".
				"COUNT(id) AS cardinality ".
				"FROM (SELECT id, CEIL(ROW_NUMBER() OVER (ORDER BY id) / %d) AS batch FROM (%s) AS deduped) AS batched ".
				"GROUP BY batch",
				$db->sqlUuidToBin('UUID()'),
				$queue->id,
				$queue_job->id,
				$batch_size,
				$inner_select_sql
			);
			$db->ExecuteMaster($sql);

			echo json_encode([
				'status'  => true,
				'job_id'  => $queue_job->id,
				'view_id' => $view_id,
			]);

		} catch (Exception_DevblocksAjaxError $e) {
			echo json_encode(['status' => false, 'error' => $e->getMessage()]);

		} catch (Throwable $e) {
			DevblocksPlatform::logException($e);
			echo json_encode(['status' => false, 'error' => 'An unexpected error occurred.']);
		}
	}

	private function _internalAction_saveCustomize() {
		$translate = DevblocksPlatform::getTranslationService();
		$active_worker = CerberusApplication::getActiveWorker();
		
		if('POST' != DevblocksPlatform::getHttpMethod())
			DevblocksPlatform::dieWithHttpError(null, 405);
		
		$id = DevblocksPlatform::importGPC($_POST['id'] ?? null, 'string');
		$columns = DevblocksPlatform::importGPC($_POST['columns'] ?? null, 'array', []);
		$num_rows = DevblocksPlatform::importGPC($_POST['num_rows'] ?? null, 'integer',10);
		$options = DevblocksPlatform::importGPC($_POST['view_options'] ?? null, 'array', []);
		$field_deletes = DevblocksPlatform::importGPC($_POST['field_deletes'] ?? null, 'array',[]);
		
		// Sanitize
		$num_rows = DevblocksPlatform::intClamp($num_rows, 1, 500);
		
		// [Security] Filter custom fields
		$custom_fields = DAO_CustomField::getAll();
		foreach($columns as $idx => $column) {
			if(DevblocksPlatform::strStartsWith($column, 'cf_')) {
				$field_id = intval(substr($column, 3));
				@$field = $custom_fields[$field_id]; /* @var $field Model_CustomField */
				
				// Is this a valid custom field?
				if(empty($field)) {
					unset($columns[$idx]);
					continue;
				}
				
				// Do we have permission to see it?
				if(!empty($field->group_id)
					&& !$active_worker->isGroupMember($field->group_id)) {
					unset($columns[$idx]);
					continue;
				}
			}
		}
		
		if(!($view = C4_AbstractViewLoader::getView($id)))
			DevblocksPlatform::dieWithHttpError(null, 404);
		
		// [TODO] This saves $options even when they're hidden (e.g. header color)
		$view->doCustomize($columns, $num_rows, $options);
		
		$is_custom = $view->isCustom();
		$is_trigger = DevblocksPlatform::strStartsWith($id, '_trigger_');
		
		if($is_custom || $is_trigger) {
			$title = DevblocksPlatform::importGPC($_POST['title'] ?? null, 'string', $translate->_('views.new_list'));
			$view->name = $title;
		}
		
		if($is_custom) {
			$params_required_query = DevblocksPlatform::importGPC($_POST['params_required_query'] ?? null, 'string', '');
			$view->setParamsRequiredQuery($params_required_query);
		}
		
		// Reset the paging
		$view->renderPage = 0;
		
		// Handle worklists specially
		if($is_custom) {
			// Check the custom workspace
			try {
				$worklist_id = intval(substr($id,5));
				
				if(empty($worklist_id))
					throw new Exception("Invalid worklist ID.");
				
				if(null == ($list_model = DAO_WorkspaceList::get($worklist_id)))
					throw new Exception("Can't load worklist.");
				
				if(null == ($workspace_tab = DAO_WorkspaceTab::get($list_model->workspace_tab_id)))
					throw new Exception("Can't load workspace tab.");
				
				if(null == ($workspace_page = DAO_WorkspacePage::get($workspace_tab->workspace_page_id)))
					throw new Exception("Can't load workspace page.");
				
				if(!Context_WorkspacePage::isWriteableByActor($workspace_page, $active_worker)) {
					throw new Exception("Permission denied to edit workspace.");
				}
				
				// Nuke legacy required criteria on custom views
				if(is_array($field_deletes) && !empty($field_deletes)) {
					foreach($field_deletes as $field_delete) {
						unset($list_model->params_required[$field_delete]);
					}
				}
				
			} catch(Exception $e) {
				return;
			}
			
			// Don't auto-persist this worklist
			$view->setAutoPersist(false);
			$view->persist();
			
			// Persist
			
			$fields = [
				DAO_WorkspaceList::NAME => $title,
				DAO_WorkspaceList::OPTIONS_JSON => json_encode($options),
				DAO_WorkspaceList::COLUMNS_JSON => json_encode($view->view_columns),
				DAO_WorkspaceList::RENDER_LIMIT => $view->renderLimit,
				DAO_WorkspaceList::PARAMS_EDITABLE_JSON => json_encode([]),
				DAO_WorkspaceList::PARAMS_REQUIRED_JSON => json_encode($list_model->params_required),
				DAO_WorkspaceList::PARAMS_REQUIRED_QUERY => $params_required_query,
				DAO_WorkspaceList::RENDER_SORT_JSON => json_encode($view->getSorts()),
				DAO_WorkspaceList::RENDER_SUBTOTALS => $view->renderSubtotals,
			];
			
			DAO_WorkspaceList::update($worklist_id, $fields);
			
			DAO_WorkspaceList::onUpdateByActor($active_worker, $fields, $worklist_id);
		}
	}
	
	private function _internalAction_showQuickSearchPopup() {
		$view_id = DevblocksPlatform::importGPC($_REQUEST['view_id'] ?? null,'string','');
		
		if(null == ($view = C4_AbstractViewLoader::getView($view_id)))
			return;
		
		$tpl = DevblocksPlatform::services()->template();
		$tpl->assign('view_id', $view_id);
		$tpl->assign('view', $view);
		
		$tpl->display('devblocks:cerberusweb.core::search/quick_search_popup.tpl');
	}
	
	private function _internalAction_subtotal() {
		$view_id = DevblocksPlatform::importGPC($_REQUEST['view_id'] ?? null,'string','');
		$toggle = DevblocksPlatform::importGPC($_REQUEST['toggle'] ?? null,'integer',0);
		$category = DevblocksPlatform::importGPC($_REQUEST['category'] ?? null,'string','');
		
		if(null == ($view = C4_AbstractViewLoader::getView($view_id)))
			return;
		
		// Check the interface
		if(!$view instanceof IAbstractView_Subtotals)
			return;
		
		if(!$toggle && !$category)
			$category = $view->renderSubtotals;
		
		$tpl = DevblocksPlatform::services()->template();
		$tpl->assign('view_id', $view_id);
		$tpl->assign('view', $view);
		
		$fields = $view->getSubtotalFields();
		$tpl->assign('subtotal_fields', $fields);
		
		// If we're toggling on/off, persist our preference
		if($toggle) {
			// hidden->shown
			if(empty($view->renderSubtotals)) {
				$view->renderSubtotals = key($fields);
				
			// hidden->shown ('__' prefix means hidden w/ pref)
			} elseif(DevblocksPlatform::strStartsWith($view->renderSubtotals,'__')) {
				$key = ltrim($view->renderSubtotals,'_');
				// Make sure the desired key still exists
				$view->renderSubtotals = isset($fields[$key]) ? $key : key($fields);
				
			} else { // shown->hidden
				$view->renderSubtotals = '__' . $view->renderSubtotals;
				
			}
			
		} else {
			$view->renderSubtotals = $category;
			
		}
		
		// If hidden, no need to draw template
		if(empty($view->renderSubtotals) || DevblocksPlatform::strStartsWith($view->renderSubtotals,'__'))
			return;
		
		$view->renderSubtotals();
	}
	
	private function _internalAction_serializeView() {
		DevblocksPlatform::services()->http()->setHeader('Content-Type', 'application/json; charset=utf-8');
		
		$view_id = DevblocksPlatform::importGPC($_POST['view_id'] ?? null, 'string');
		$context = DevblocksPlatform::importGPC($_POST['context'] ?? null, 'string');
		
		if('POST' != DevblocksPlatform::getHttpMethod())
			DevblocksPlatform::dieWithHttpError(null, 405);
		
		if(null != ($view = C4_AbstractViewLoader::getView($view_id))) {
			echo json_encode(array(
				'view_name' => $view->name,
				'worklist_model' => C4_AbstractViewLoader::serializeViewToAbstractJson($view, $context),
			));
		}
		
		exit;
	}
	
	private function _internalAction_renderImportPopup() {
		$active_worker = CerberusApplication::getActiveWorker();
		
		$layer = DevblocksPlatform::importGPC($_REQUEST['layer'] ?? null,'string');
		$context = DevblocksPlatform::importGPC($_REQUEST['context'] ?? null,'string','');
		$view_id = DevblocksPlatform::importGPC($_REQUEST['view_id'] ?? null,'string','');
		
		if(null == ($context_ext = Extension_DevblocksContext::get($context)))
			DevblocksPlatform::dieWithHttpError(null, 404);
		
		if(!($context_ext instanceof IDevblocksContextImport))
			DevblocksPlatform::dieWithHttpError(null, 403);
		
		if(!$active_worker->hasPriv(sprintf('contexts.%s.create', $context_ext->id)))
			DevblocksPlatform::dieWithHttpError(null, 403);
		
		if(!$active_worker->hasPriv(sprintf('contexts.%s.import', $context_ext->id)))
			DevblocksPlatform::dieWithHttpError(null, 403);
		
		$tpl = DevblocksPlatform::services()->template();
		
		// Template
		
		$tpl->assign('layer', $layer);
		$tpl->assign('context', $context_ext->id);
		$tpl->assign('view_id', $view_id);
		
		$tpl->display('devblocks:cerberusweb.core::internal/import/popup_upload.tpl');
	}
	
	/**
	 * Every import step needs an importable record type and permission to create and import it.
	 */
	private function _requireImportPrivs(string $context) : Extension_DevblocksContext {
		$active_worker = CerberusApplication::getActiveWorker();

		if(!($context_ext = Extension_DevblocksContext::get($context)))
			DevblocksPlatform::dieWithHttpError(null, 404);

		if(!($context_ext instanceof IDevblocksContextImport))
			DevblocksPlatform::dieWithHttpError(null, 403);

		if(!$active_worker->hasPriv(sprintf('contexts.%s.create', $context_ext->id)))
			DevblocksPlatform::dieWithHttpError(null, 403);

		if(!$active_worker->hasPriv(sprintf('contexts.%s.import', $context_ext->id)))
			DevblocksPlatform::dieWithHttpError(null, 403);

		return $context_ext;
	}

	private function _internalAction_parseImportFile() {
		if('POST' != DevblocksPlatform::getHttpMethod())
			DevblocksPlatform::dieWithHttpError(null, 405);

		$this->_requireImportPrivs(DevblocksPlatform::importGPC($_POST['context'] ?? null, 'string', ''));

		$file = $_FILES['import_file'] ?? null;

		if(!is_array($file) || empty($file['tmp_name'] ?? null))
			DevblocksPlatform::dieWithHttpError(null, 404);
		
		$filename = basename($file['tmp_name']);
		$new_filename = APP_TEMP_PATH . '/' . $filename;
		
		if(!rename($file['tmp_name'], $new_filename))
			DevblocksPlatform::dieWithHttpError(null, 403);
		
		DevblocksPlatform::services()->http()->setHeader('Content-Type', 'application/json; charset=utf-8');
		
		$expires_at = $inputs['expires'] ?? (time() + 86400); // 1d TTL
		$resource_token = DevblocksPlatform::services()->string()->uuid();
		
		if(!($fp = fopen($new_filename, 'r')))
			DevblocksPlatform::dieWithHttpError(null, 500);
		
		$mime_type = 'text/csv';
		
		// Peek at the first byte to check the format
		if(fread($fp, 1) == '{') $mime_type = 'text/jsonl';
		fseek($fp, 0); // rewind
		
		$resource_id = \DAO_AutomationResource::create([
			\DAO_AutomationResource::NAME => $file['name'],
			\DAO_AutomationResource::MIME_TYPE => $mime_type,
			\DAO_AutomationResource::TOKEN => $resource_token,
			\DAO_AutomationResource::EXPIRES_AT => $expires_at,
		]);
		
		if(is_resource($fp)) {
			\Storage_AutomationResource::put($resource_id, $fp);
			fclose($fp);
		}
		
		$this->_rememberImportToken($resource_token);
		
		echo json_encode([
			'import_token' => $resource_token,
			'mime_type' => $mime_type
		]);
		
		DevblocksPlatform::exit();
	}
	
	private function _internalAction_renderImportMappingPopup() {
		$tpl = DevblocksPlatform::services()->template();
		$active_worker = CerberusApplication::getActiveWorker();
		
		$layer = DevblocksPlatform::importGPC($_REQUEST['layer'] ?? null,'string');
		$context = DevblocksPlatform::importGPC($_REQUEST['context'] ?? null,'string','');
		$view_id = DevblocksPlatform::importGPC($_REQUEST['view_id'] ?? null,'string','');
		$import_token = DevblocksPlatform::importGPC($_REQUEST['import_token'] ?? null,'string','');
		
		if(!($context_ext = Extension_DevblocksContext::get($context)))
			DevblocksPlatform::dieWithHttpError(null, 404);
		
		if(!($context_ext instanceof IDevblocksContextImport))
			DevblocksPlatform::dieWithHttpError(null, 403);
		
		if(!$active_worker->hasPriv(sprintf('contexts.%s.create', $context_ext->id)))
			DevblocksPlatform::dieWithHttpError(null, 403);
		
		if(!$active_worker->hasPriv(sprintf('contexts.%s.import', $context_ext->id)))
			DevblocksPlatform::dieWithHttpError(null, 403);
		
		// Keys
		$keys = $context_ext->importGetKeys();
		$this->_filterImportCustomFields($keys);
		$tpl->assign('keys', $keys);
		
		// Read the first line from the file
		if(!$this->_isOwnImportToken($import_token) || !($automation_resource = DAO_AutomationResource::getByToken($import_token)))
			DevblocksPlatform::dieWithHttpError(null, 500);
		
		$fp = DevblocksPlatform::getTempFile();
		
		if(!($automation_resource->getFileContents($fp)))
			DevblocksPlatform::dieWithHttpError(null, 500);
		
		// Is this CSV or JSON?
		if($automation_resource->mime_type == 'text/jsonl') {
			$line = fgets($fp);
			
			// The line must be a JSON-encoded object with keys
			if(false === ($json = json_decode($line, true)) || !is_array($json))
				DevblocksPlatform::dieWithHttpError(null, 500);
			
			$columns = array_keys($json);
		
		} else {
			// In a CSV file, the first line is assumed to be the header names
			if(false === ($columns = fgetcsv($fp, escape:'')))
				DevblocksPlatform::dieWithHttpError(null, 500);
		}
		
		fclose($fp);

		$tpl->assign('columns', $columns);

		// Reload last mapping for this (context, format, columns) tuple
		$import_pref_suffix = $this->_buildImportMappingPrefSuffix($context_ext, $automation_resource, $columns);
		$saved_mapping = DAO_WorkerPref::getAsJson($active_worker->id, 'worklist.import_mapping.' . $import_pref_suffix) ?: [];

		$tpl->assign('saved_mapping', $saved_mapping);
		$tpl->assign('import_pref_suffix', $import_pref_suffix);

		// Template

		$tpl->assign('layer', $layer);
		$tpl->assign('context', $context_ext->id);
		$tpl->assign('view_id', $view_id);
		$tpl->assign('import_token', $import_token);

		$tpl->display('devblocks:cerberusweb.core::internal/import/popup_mapping.tpl');
	}
	
	private function _buildImportMappingPrefSuffix(Extension_DevblocksContext $context_ext, Model_AutomationResource $resource, array $columns) : string {
		$format = $resource->mime_type === 'text/jsonl' ? 'jsonl' : 'csv';
		$hash = substr(hash('sha256', $context_ext->id . "\0" . json_encode($columns)), 0, 16);

		return sprintf('%s.%s', $format, $hash);
	}

	private function _filterImportCustomFields(&$keys) {
		if(!CerberusApplication::getActiveWorker())
			return;
		
		$custom_fields = DAO_CustomField::getAll();
		$custom_fieldsets = DAO_CustomFieldset::getAll();
		
		if(is_array($keys))
			foreach(array_keys($keys) as $key) {
				if(!DevblocksPlatform::strStartsWith($key, 'cf_'))
					continue;
				
				$cfield_id = substr($key, 3);
				
				if(!isset($custom_fields[$cfield_id])) {
					unset($keys[$key]);
					continue;
				}
				
				$cfield = $custom_fields[$cfield_id];
				
				if(!$cfield->custom_fieldset_id)
					continue;
				
				if(!($cfieldset = ($custom_fieldsets[$cfield->custom_fieldset_id] ?? null))) {
					unset($keys[$key]);
					continue;
				}
				
				if($cfieldset->owner_context == CerberusContexts::CONTEXT_BOT) {
					unset($keys[$key]);
					continue;
				}
			}
	}
	
	private function _internalAction_importPreview() {
		$tpl = DevblocksPlatform::services()->template();

		if('POST' != DevblocksPlatform::getHttpMethod())
			DevblocksPlatform::dieWithHttpError(null, 405);

		$context = DevblocksPlatform::importGPC($_POST['context'] ?? null, 'string','');
		$import_token = DevblocksPlatform::importGPC($_POST['import_token'] ?? null, 'string','');

		$this->_requireImportPrivs($context);

		$field = DevblocksPlatform::importGPC($_POST['field'] ?? null, 'array', []);
		$column = DevblocksPlatform::importGPC($_POST['column'] ?? null, 'array', []);
		$column_custom = DevblocksPlatform::importGPC($_POST['column_custom'] ?? null, 'array', []);
		$sync_dupes = DevblocksPlatform::importGPC($_POST['sync_dupes'] ?? null, 'array', []);
		
		DevblocksPlatform::services()->http()->setHeader('Content-Type', 'application/json; charset=utf-8');
		
		try {
			if (!$this->_isOwnImportToken($import_token) || !($automation_resource = DAO_AutomationResource::getByToken($import_token)))
				throw new Exception_DevblocksValidationError("The import file does not exist.");
			
			$importer = new FileImporter($automation_resource, $context);
			
			$error = null;
			$mapping = new FileImporter\Mapping($field, $column, $column_custom, $sync_dupes);
			
			if(!$importer->validate($mapping, $error))
				throw new Exception_DevblocksValidationError($error);
			
			$line_offsets = $importer->getFileRecordOffsets(limit: 10, skip_csv_headings: true);
			
			$preview = array_map(
				fn($offset) => $importer->getFileRecordByOffset($offset[1], $offset[2], $mapping),
				$line_offsets
			);
			
			// A preview only shows existing orgs and addresses, and creates nothing
			$preview = $importer->bulkFormatRecordFields($preview, $mapping, create_missing: false);
			
			// Strip the raw line data
			$preview = array_map(fn($record) => array_diff_key($record, ['line'=>true]), $preview);
			
			$preview = $importer->bulkTagUpserts($preview, $mapping);

			// Flatten multi-value fields (list/multi-checkbox custom fields) for display
			$preview = array_map(function($record) {
				if(is_array($record['values'] ?? null)) {
					$record['values'] = array_map(
						fn($v) => is_array($v) ? implode(', ', $v) : $v,
						$record['values']
					);
				}
				return $record;
			}, $preview);

			$tpl->assign('record_ext', $importer->getRecordExtension());
			$tpl->assign('keys', $importer->getRecordKeys());
			$tpl->assign('preview', $preview);
			
			$preview_html = $tpl->fetch('devblocks:cerberusweb.core::internal/import/preview.tpl');
			
			echo json_encode([
				'preview_output' => $preview_html,
			]);
			
		} catch (Exception_DevblocksValidationError $e) {
			echo json_encode([
				'status' => false,
				'error' => $e->getMessage(),
			]);
			
		} catch (Throwable $e) {
			DevblocksPlatform::logException($e);
			
			echo json_encode([
				'status' => false,
				'error' => 'An unexpected error occurred.',
			]);
		}
	}
	
	private function _internalAction_saveImport() {
		$queue_service = DevblocksPlatform::services()->queue();
		$active_worker = CerberusApplication::getActiveWorker();
		
		if('POST' != DevblocksPlatform::getHttpMethod())
			DevblocksPlatform::dieWithHttpError(null, 405);
		
		$context = DevblocksPlatform::importGPC($_POST['context'] ?? null, 'string','');
		$import_token = DevblocksPlatform::importGPC($_POST['import_token'] ?? null, 'string','');
		
		$field = DevblocksPlatform::importGPC($_POST['field'] ?? null, 'array', []);
		$column = DevblocksPlatform::importGPC($_POST['column'] ?? null, 'array', []);
		$column_custom = DevblocksPlatform::importGPC($_POST['column_custom'] ?? null, 'array', []);
		$sync_dupes = DevblocksPlatform::importGPC($_POST['sync_dupes'] ?? null, 'array', []);
		
		DevblocksPlatform::services()->http()->setHeader('Content-Type', 'application/json; charset=utf-8');
		
		try {
			if(!$this->_isOwnImportToken($import_token) || !($automation_resource = DAO_AutomationResource::getByToken($import_token)))
				throw new Exception_DevblocksValidationError("The import file does not exist.");
			
			$importer = new FileImporter($automation_resource, $context);
			
			$context_ext = $importer->getRecordExtension();
			
			if(!$active_worker->hasPriv(sprintf('contexts.%s.create', $context_ext->id)))
				DevblocksPlatform::dieWithHttpError(null, 403);
			
			if(!$active_worker->hasPriv(sprintf('contexts.%s.import', $context_ext->id)))
				DevblocksPlatform::dieWithHttpError(null, 403);
			
			$error = null;
			$mapping = new FileImporter\Mapping($field, $column, $column_custom, $sync_dupes);

			if(!$importer->validate($mapping, $error))
				throw new Exception_DevblocksValidationError($error);

			// Remember this mapping. Client supplies only the {format}.{hash} suffix;
			// server owns the prefix. A forged suffix is harmless — the next render
			// computes the real hash and won't find what the client wrote.
			$import_pref_suffix = DevblocksPlatform::importGPC($_POST['import_pref_suffix'] ?? null, 'string', '');

			if($active_worker && preg_match('/^(?:csv|jsonl)\.[a-f0-9]{16}$/', $import_pref_suffix)) {
				$mapping_to_save = [];
				$fields = $mapping->getFields();
				$columns_map = $mapping->getColumns();
				$custom_map = $mapping->getCustomColumns();
				$sync_set = array_flip($mapping->getSyncColumns());

				foreach($fields as $idx => $token) {
					$mapping_to_save[$token] = [
						'column' => (string)($columns_map[$idx] ?? ''),
						'column_custom' => (string)($custom_map[$idx] ?? ''),
						'sync_dupes' => isset($sync_set[$token]),
					];
				}

				DAO_WorkerPref::setAsJson($active_worker->id, 'worklist.import_mapping.' . $import_pref_suffix, $mapping_to_save);
			}

			$queue = DAO_Queue::getByName('cerb.records.import');
			$aliases = Extension_DevblocksContext::getAliasesForContext($context_ext->manifest);
			
			$line_offsets = $importer->getFileRecordOffsets(skip_csv_headings: true);
			
			$record_count = count($line_offsets);
			
			$queue_job = new Model_QueueJob();
			$queue_job->queue_id = $queue->id;
			$queue_job->name = sprintf('Import %s: %s', $aliases['plural'] ?? $aliases['uri'] ?? $context_ext->id, $automation_resource->name);
			$queue_job->status_id = QueueJobStatus::RUNNING->value;
			$queue_job->count_total = $record_count;
			$queue_job->worker_id = $active_worker->id ?? 0;
			$queue_job->metadata = [
				'context' => $context_ext->id,
				'import_token' => $import_token,
				'format' => $importer->getImportFormat(),
				'mapping' => [
					'field' => $mapping->getFields(),
					'column' => $mapping->getColumns(),
					'column_custom' => $mapping->getCustomColumns(),
					'sync_dupes' => $mapping->getSyncColumns(),
				]
			];
			$queue_job = DAO_QueueJob::createFromModel($queue_job);
			
			// Create 500 queue messages at once
			foreach(array_chunk($line_offsets, 500) as $chunk) {
				$queue_service->enqueue($queue->name, $chunk, job_id: $queue_job->id);
			}
			
			$results = [
				'status' => true,
				'job_id' => $queue_job->id ?? 0,
			];
			
			echo json_encode($results);
			
		} catch (Exception_DevblocksValidationError $e) {
			echo json_encode([
				'status' => false,
				'error' => $e->getMessage(),
			]);
			
		} catch (Throwable $e) {
			DevblocksPlatform::logException($e);
			
			echo json_encode([
				'status' => false,
				'error' => 'An unexpected error occurred.',
			]);
		}
	}
	
	/**
	 * (ACL) Import uploads are only usable from the session that uploaded them
	 */
	private function _rememberImportToken(string $import_token) : void {
		if(!($visit = CerberusApplication::getVisit()))
			return;
		
		$tokens = $visit->get('worklist_import_tokens', []);
		$tokens[] = $import_token;
		$visit->set('worklist_import_tokens', array_slice($tokens, -25));
	}
	
	private function _isOwnImportToken(string $import_token) : bool {
		if(!$import_token || !($visit = CerberusApplication::getVisit()))
			return false;
		
		return in_array($import_token, $visit->get('worklist_import_tokens', []), true);
	}
}
