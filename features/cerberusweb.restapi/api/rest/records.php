<?php
class ChRest_Records extends Extension_RestController {
	function getAction($stack) {
		@$alias = array_shift($stack);
		@$action = array_shift($stack);
		
		// (Security) No extra path segments (e.g. an API key's allowed paths only match the full path)
		if($stack)
			$this->error(self::ERRNO_NOT_FOUND);
		
		switch($action) {
			case 'search':
				if(!($context = $this->_getContextByAliasOrId($alias)))
					$this->error(self::ERRNO_NOT_FOUND);
				
				$this->_getContextSearch($context);
				break;
				
			default:
				if(!is_numeric($action) || !($context = $this->_getContextByAliasOrId($alias)))
					$this->error(self::ERRNO_NOT_FOUND);
				
				array_unshift($stack, $action);
				$this->_getContextRecord($context, $stack);
				break;
		}
		
		$this->error(self::ERRNO_NOT_IMPLEMENTED);
	}
	
	function patchAction($stack) {
		@$alias = array_shift($stack);
		@$action = array_shift($stack);
		
		// (Security) No extra path segments (e.g. an API key's allowed paths only match the full path)
		if($stack)
			$this->error(self::ERRNO_NOT_FOUND);
		
		switch($action) {
			case 'upsert':
				if(!($context = $this->_getContextByAliasOrId($alias)))
					$this->error(self::ERRNO_NOT_FOUND);
				
				$this->_upsertContextRecord($context, $stack);
				break;
		}
		
		$this->error(self::ERRNO_NOT_IMPLEMENTED);
	}
	
	function putAction($stack) {
		@$alias = array_shift($stack);
		@$action = array_shift($stack);
		
		// (Security) No extra path segments (e.g. an API key's allowed paths only match the full path)
		if($stack)
			$this->error(self::ERRNO_NOT_FOUND);
		
		switch($action) {
			default:
				if(!is_numeric($action) || !($context = $this->_getContextByAliasOrId($alias)))
					$this->error(self::ERRNO_NOT_FOUND);
				
				array_unshift($stack, $action);
				$this->_updateContextRecord($context, $stack);
				break;
		}
		
		$this->error(self::ERRNO_NOT_IMPLEMENTED);
	}
	
	function postAction($stack) {
		@$alias = array_shift($stack);
		@$action = array_shift($stack);
		
		// (Security) No extra path segments (e.g. an API key's allowed paths only match the full path)
		if($stack)
			$this->error(self::ERRNO_NOT_FOUND);
		
		switch($action) {
			case 'create':
				if(!($context = $this->_getContextByAliasOrId($alias)))
					$this->error(self::ERRNO_NOT_FOUND);
				
				$this->_createContextRecord($context, $stack);
				break;
		}
		
		$this->error(self::ERRNO_NOT_IMPLEMENTED);
	}
	
	function deleteAction($stack) {
		@$alias = array_shift($stack);
		@$action = array_shift($stack);
		
		// (Security) No extra path segments (e.g. an API key's allowed paths only match the full path)
		if($stack)
			$this->error(self::ERRNO_NOT_FOUND);
		
		switch($action) {
			default:
				if(!is_numeric($action) || !($context = $this->_getContextByAliasOrId($alias)))
					$this->error(self::ERRNO_NOT_FOUND);
				
				array_unshift($stack, $action);
				$this->_deleteContextRecord($context, $stack);
				break;
		}
		
		$this->error(self::ERRNO_NOT_IMPLEMENTED);
	}
	
	private function _getContextByAliasOrId($name) {
		if(($context = Extension_DevblocksContext::getByAlias($name, false))) {
			return $context;
			
		} else if(($context = Extension_DevblocksContext::get($name, false))) {
			return $context;
		}
		
		return false;
	}
	
	private function _verifyContextString($string) {
		list($context, $context_id) = array_pad(explode(':', $string, 2), 2, null);
		return $this->_verifyContext($context, $context_id);
	}
	
	private function _verifyContext($context, $context_id) {
		$active_worker = CerberusApplication::getActiveWorker();
		
		if(!($context_ext = Extension_DevblocksContext::get($context)))
			return false;
		
		if(false === (CerberusContexts::isReadableByActor($context, $context_id, $active_worker)))
			return false;
		
		if(!($meta = $context_ext->getMeta($context_id ?? 0)))
			return false;
		
		return array(
			'context' => $context,
			'context_id' => intval($context_id),
			'meta' => $meta,
		);
	}
	
	private function _upsertContextRecord(DevblocksExtensionManifest $context) {
		$query = DevblocksPlatform::importGPC($_REQUEST['query'] ?? null, 'string', '');
		
		if(empty($query))
			$this->error(self::ERRNO_PARAM_REQUIRED, "The 'query' parameter is required.");
		
		if(!($context_ext = $context->createInstance())) /* @var $context_ext Extension_DevblocksContext */
			$this->error(self::ERRNO_NOT_IMPLEMENTED);
		
		if(!($view = $context_ext->getChooserView()))
			$this->error(self::ERRNO_NOT_IMPLEMENTED);
		
		$view->setAutoPersist(false);
		$view->addParamsWithQuickSearch($query, true);
		
		// (ACL) Search with the worker's own permissions. A record they can't read is treated as no match,
		// so the outcome can't be used to learn anything about records they can't see.
		$view->renderPage = 0;
		$view->renderLimit = 100;
		
		list($results, $total) = $view->getData();
		
		// Only count matches the worker can read (record types whose worklists don't filter by permission)
		if($total && $total == count($results)) {
			$readable = CerberusContexts::isReadableByActor($context->id, array_keys($results), CerberusApplication::getActiveWorker());
			$results = array_intersect_key($results, array_filter(is_array($readable) ? $readable : []));
			$total = count($results);
		}
		
		if(0 == $total) {
			$this->_createContextRecord($context);
			
		} elseif (1 == $total) {
			$this->_updateContextRecord($context, [key($results)]);
			
		} else {
			$this->error(self::ERRNO_NOT_FOUND, "An upsert query must match exactly one or zero records.");
		}
	}
	
	private function _createContextRecord(DevblocksExtensionManifest $context) {
		$fields = DevblocksPlatform::importGPC($_REQUEST['fields'] ?? null, 'array', []);
		
		$active_worker = CerberusApplication::getActiveWorker();
		
		if(empty($context->id))
			$this->error(self::ERRNO_NOT_FOUND, "Invalid context.");
		
		// Make sure we can create records of this type
		if(!$context->hasOption('records'))
			$this->error(self::ERRNO_NOT_IMPLEMENTED);
		
		$context_ext = $context->createInstance(); /* @var $context_ext Extension_DevblocksContext */
		
		// Make sure the worker has access to create records of this type
		if(!$active_worker->hasPriv(sprintf("contexts.%s.create", $context_ext->id)))
			$this->error(self::ERRNO_ACL, DevblocksPlatform::translate('error.core.no_acl.create'));
		
		$dao_class = $context_ext->getDaoClass();
		$dao_fields = $custom_fields = [];
		
		// Fail of there's no DAO::create() method
		if(!method_exists($dao_class, 'create'))
			$this->error(self::ERRNO_NOT_IMPLEMENTED);
		
		$error = null;
		
		if(!$context_ext->getDaoFieldsFromKeysAndValues($fields, $dao_fields, $custom_fields, $error))
			$this->error(self::ERRNO_PARAM_INVALID, $error);
		
		if(is_array($dao_fields))
		if(!$dao_class::validate($dao_fields, $error))
			$this->error(self::ERRNO_PARAM_INVALID, $error);
		
		if($custom_fields)
		if(!DAO_CustomField::validateCustomFields($custom_fields, $context_ext->id, $error))
			$this->error(self::ERRNO_PARAM_INVALID, $error);

		// Check implementation permissions
		if(!$dao_class::onBeforeUpdateByActor($active_worker, $dao_fields, null, $error))
			$this->error(self::ERRNO_PARAM_INVALID, $error);
		
		if(!($id = $dao_class::create($dao_fields)))
			$this->error(self::ERRNO_PARAM_INVALID, "Failed to create the record.");
		
		$dao_class::onUpdateByActor($active_worker, $dao_fields, $id);
		
		if($custom_fields)
			DAO_CustomFieldValue::formatAndSetFieldValues($context_ext->id, $id, $custom_fields);
		
		$this->_getContextRecord($context_ext->manifest, [$id]);
	}
	
	private function _updateContextRecord(DevblocksExtensionManifest $context, array $stack) {
		@$id = intval(array_shift($stack));
		$fields = DevblocksPlatform::importGPC($_REQUEST['fields'] ?? null, 'array', []);
		
		$active_worker = CerberusApplication::getActiveWorker();
		
		if(empty($context->id))
			$this->error(self::ERRNO_NOT_FOUND, "Invalid context.");
		
		// Make sure we can create records of this type
		if(!$context->hasOption('records'))
			$this->error(self::ERRNO_NOT_IMPLEMENTED);
		
		$context_ext = $context->createInstance(); /* @var $context_ext Extension_DevblocksContext */
		
		$models = $context_ext->getModelObjects([$id]);
		
		if(!isset($models[$id]))
			$this->error(self::ERRNO_NOT_FOUND, sprintf("Record #%d not found", $id));
		
		if(!CerberusContexts::isWriteableByActor($context->id, $models[$id], $active_worker))
			$this->error(self::ERRNO_ACL, DevblocksPlatform::translate('error.core.no_acl.edit'));
		
		$dao_class = $context_ext->getDaoClass();
		$dao_fields = $custom_fields = [];
		
		$error = null;
		
		if(!method_exists($dao_class, 'update'))
			$this->error(self::ERRNO_NOT_IMPLEMENTED);
		
		if(!method_exists($context_ext, 'getDaoFieldsFromKeysAndValues'))
			$this->error(self::ERRNO_NOT_IMPLEMENTED);
		
		if(!$context_ext->getDaoFieldsFromKeysAndValues($fields, $dao_fields, $custom_fields, $error))
			$this->error(self::ERRNO_PARAM_INVALID, $error);
		
		if(is_array($dao_fields))
		if(!$dao_class::validate($dao_fields, $error, $id))
			$this->error(self::ERRNO_PARAM_INVALID, $error);
		
		if($custom_fields)
		if(!DAO_CustomField::validateCustomFields($custom_fields, $context_ext->id, $error))
			$this->error(self::ERRNO_PARAM_INVALID, $error);
		
		if(!$dao_class::onBeforeUpdateByActor($active_worker, $dao_fields, $id, $error))
			$this->error(self::ERRNO_PARAM_INVALID, $error);
		
		$dao_class::update($id, $dao_fields);
		
		$dao_class::onUpdateByActor($active_worker, $dao_fields, $id);
		
		if($custom_fields)
			DAO_CustomFieldValue::formatAndSetFieldValues($context_ext->id, $id, $custom_fields);
		
		$this->_getContextRecord($context_ext->manifest, [$id]);
	}
	
	private function _deleteContextRecord(DevblocksExtensionManifest $context, array $stack) {
		@$id = intval(array_shift($stack));
		
		$active_worker = CerberusApplication::getActiveWorker();
		
		if(empty($context->id))
			$this->error(self::ERRNO_NOT_FOUND, "Invalid context.");
		
		$context_ext = $context->createInstance(); /* @var $context_ext Extension_DevblocksContext */

		$dao_class = $context_ext->getDaoClass();
		
		if(!method_exists($dao_class, 'get') || false == ($model = $dao_class::get($id)))
			$this->error(self::ERRNO_NOT_FOUND, sprintf("Record #%d not found", $id));
		
		if(!$active_worker->hasPriv(sprintf("contexts.%s.delete", $context_ext->id)))
			$this->error(self::ERRNO_ACL, DevblocksPlatform::translate('error.core.no_acl.delete'));
		
		if(!CerberusContexts::isDeletableByActor($context->id, $model, $active_worker))
			$this->error(self::ERRNO_ACL, DevblocksPlatform::translate('error.core.no_acl.delete'));
		
		$dicts = DevblocksDictionaryDelegate::getDictionariesFromModels([$model->id => $model], $context->id);
		
		if(($dict = $dicts[$model->id] ?? null)) {
			CerberusContexts::logActivityRecordDelete($context_ext, $model->id, $dict->_label);
		}
		
		$dao_class::delete($id);
		
		$this->success([]);
	}
	
	private function _getContextRecord(DevblocksExtensionManifest $context, array $stack) {
		$id = intval(array_shift($stack));
		$show_meta = DevblocksPlatform::importVar($_REQUEST['show_meta'] ?? null, 'boolean', false);
		
		$active_worker = CerberusApplication::getActiveWorker();
		
		if(empty($context->id))
			$this->error(self::ERRNO_NOT_FOUND);
		
		// Check read permission
		if(!CerberusContexts::isReadableByActor($context->id, $id, $active_worker))
			$this->error(self::ERRNO_ACL, DevblocksPlatform::translate('error.core.no_acl.view'));
		
		$container = $this->search(
			[],
			null, // 'id'
			true,
			1,
			10,
			[
				'query' => 'id:' . $id,
			],
			$context
		);
		
		if(is_array($container) && isset($container['results']) && isset($container['results'][$id])) {
			$container = $container['results'][$id];
			
			if($show_meta) {
				$this->_includeContextMeta($context, $container);
			}
			
			$this->success($container);
		}

		// Error
		$this->error(self::ERRNO_NOT_FOUND, sprintf("Invalid record %s #%d", $context->id, $id));
	}
	
	function search($filters=[], $sortToken='id', $sortAsc=1, $page=1, $limit=10, $options=[], ?DevblocksExtensionManifest $context=null) {
		$query = DevblocksPlatform::importVar($options['query'] ?? null, 'string', null);
		$show_results = DevblocksPlatform::importVar($options['show_results'] ?? null, 'boolean', true);
		$subtotals = DevblocksPlatform::importVar($options['subtotals'] ?? null, 'array', []);
		
		$limit = DevblocksPlatform::intClamp($limit, 1, 500);
		
		$params = [];
		
		if(is_null($context))
			return [];
		
		// Search
		
		$view = $this->_getSearchView(
			$context->id,
			$params,
			$limit,
			$page
		);
		
		if(!($view instanceof C4_AbstractView))
			return [];
		
		if(!empty($query) && $view instanceof IAbstractView_QuickSearch)
			$view->addParamsWithQuickSearch($query, true);
		
		// (ACL) Restrict group-scoped records in the query so totals and subtotals don't leak
		$this->_addGroupAclParam($view, $context->id);

		if($show_results)
			list($results, $total) = $view->getData();
		
		// Get subtotal data, if provided
		if(!empty($subtotals))
			$subtotal_data = $this->_handleRecordSubtotals($view, $subtotals, $context);
		
		$objects = [];
		
		if($show_results) {
			$models = CerberusContexts::getModels($context->id, array_keys($results));
			
			// (ACL) Only return records the active worker can read
			if(($context_ext = $context->createInstance()))
				$models = CerberusContexts::filterModelsByActorReadable(get_class($context_ext), $models, CerberusApplication::getActiveWorker());
			else
				$models = [];
			
			$dicts = DevblocksDictionaryDelegate::getDictionariesFromModels($models, $context->id);
			
			foreach($dicts as $dict_id => $dict)
				$objects[$dict_id] = $dict->getDictionary('', false);
		}
		
		$container = [];
		
		if($show_results) {
			$container['results'] = $objects;
			$container['total'] = intval($total);
			$container['count'] = count($objects);
			$container['page'] = intval($page);
			$container['limit'] = intval($limit);
		}
		
		if(!empty($subtotals)) {
			$container['subtotals'] = $subtotal_data;
		}
		
		return $container;
	}
	
	private function _addGroupAclParam(C4_AbstractView $view, string $context) : void {
		$active_worker = CerberusApplication::getActiveWorker();
		
		if(!$active_worker || $active_worker->is_superuser)
			return;
		
		$field_key = match($context) {
			CerberusContexts::CONTEXT_TICKET => SearchFields_Ticket::TICKET_GROUP_ID,
			CerberusContexts::CONTEXT_MESSAGE => SearchFields_Message::TICKET_GROUP_ID,
			default => null,
		};
		
		if(!$field_key)
			return;
		
		// Mirror Context_Ticket::isReadableByActor(): public groups, or private groups the worker belongs to
		$memberships = $active_worker->getMemberships();
		
		$group_ids = array_keys(array_filter(
			DAO_Group::getAll(),
			fn($group) => !$group->is_private || array_key_exists($group->id, $memberships)
		));
		
		$view->addParam(
			new DevblocksSearchCriteria(
				$field_key,
				DevblocksSearchCriteria::OPER_IN,
				$group_ids ?: [0]
			),
			'tmp_worker_acl'
		);
	}
	
	/**
	 * @param C4_AbstractView $view
	 * @param array $subtotals
	 * @param DevblocksExtensionManifest $context
	 * @return array
	 */
	protected function _handleRecordSubtotals($view, $subtotals, $context) {
		$subtotal_data = [];
		
		if(!($view instanceof IAbstractView_QuickSearch))
			return [];
		
		if(!($query_fields = $view->getQuickSearchFields()))
			return [];
		
		if(is_array($subtotals) && !empty($subtotals)) {
			foreach($subtotals as $subtotal) {
				if(null == ($query_field = $query_fields[$subtotal]))
					$this->error(self::ERRNO_SEARCH_FILTERS_INVALID, sprintf("'%s' is not a valid subtotal token.", $subtotal));
				
				if(!($field = $query_field['options']['param_key']))
					$this->error(self::ERRNO_SEARCH_FILTERS_INVALID, sprintf("'%s' is not a valid subtotal token.", $subtotal));
				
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
	
	private function _getContextSearch(DevblocksExtensionManifest $context) { 
		if(!$context->hasOption('search')) {
			$this->error(self::ERRNO_NOT_IMPLEMENTED);
		}
		
		$show_meta = DevblocksPlatform::importVar($_REQUEST['show_meta'] ?? null, 'boolean', false);
		
		$container = $this->_handlePostSearch($context);
		
		if($show_meta) {
			$this->_includeContextMeta($context, $container);
		}
		
		$this->success($container);
	}
	
	private function _includeContextMeta(DevblocksExtensionManifest $context, array &$container) {
		$context_ext = $context->createInstance();
		$token_labels = $token_values = [];
		$context_ext->getContext(null, $token_labels, $token_values);
		
		$meta_dict = DevblocksDictionaryDelegate::instance($token_values);
		$meta_dict->custom_;
		
		unset($token_labels);
		unset($token_values);
		
		$container['_meta'] = [
			'labels' => $meta_dict->_labels,
			'types' => $meta_dict->_types,
		];
	}
};