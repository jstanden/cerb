<?php
class ProfileWidget_Visualization extends Extension_ProfileWidget {
	const ID = 'cerb.profile.tab.widget.visualization';

	function __construct($manifest=null) {
		parent::__construct($manifest);
	}
	
	function invoke(string $action, Model_ProfileWidget $model) {
		$active_worker = CerberusApplication::getActiveWorker();
		
		if(!Context_ProfileWidget::isReadableByActor($model, $active_worker))
			DevblocksPlatform::dieWithHttpError(null, 403);
		
		return false;
	}
	
	function render(Model_ProfileWidget $model, $context, $context_id) {
		$data_query = DevblocksPlatform::importGPC($model->extension_params['data_query'] ?? null, 'string', '');
		$cache_ttl = DevblocksPlatform::importGPC($model->extension_params['cache_ttl'] ?? null, 'integer', 0);
		$cache_by_worker = DevblocksPlatform::importGPC($model->extension_params['cache_by_worker'] ?? null, 'integer', 0);
		$template = DevblocksPlatform::importGPC($model->extension_params['template'] ?? null, 'string', '');
		
		$tpl_builder = DevblocksPlatform::services()->templateBuilder();
		$data_service = DevblocksPlatform::services()->data();
		$cache = DevblocksPlatform::services()->cache();
		
		$active_worker = CerberusApplication::getActiveWorker();
		
		$cache_ttl = DevblocksPlatform::intClamp($cache_ttl, 0, 86400);
		
		$dict = DevblocksDictionaryDelegate::instance([
			'current_worker__context' => CerberusContexts::CONTEXT_WORKER,
			'current_worker_id' => $active_worker->id,
			'record__context' => $context,
			'record_id' => $context_id,
			'widget__context' => CerberusContexts::CONTEXT_PROFILE_WIDGET,
			'widget_id' => $model->id,
		]);
		
		try {
			$query = $tpl_builder->build($data_query, $dict);
			
			// The rendered query includes the record (and other placeholders), and results can
			// differ by the viewer's readable groups, so key on both.
			$cache_key = sprintf("profile:widget:%d:%s%s",
				$model->id,
				sha1($query . '|' . CerberusContexts::getGroupAclCacheScope()),
				$cache_by_worker ? sprintf(":%d", $active_worker->id) : ''
			);
			
			$error = null;
			
			// (ACL) Results that depend on the viewer's readable owners are only cached for that worker
			$owner_acl_uses = CerberusContexts::getOwnerAclUses();
			$worker_cache_key = $cache_key . ':worker:' . $active_worker->id;
			
			if(!$cache_ttl || !($results = $cache->load($cache_key) ?: $cache->load($worker_cache_key))) {
				if(false === ($results = $data_service->executeQuery($query, [], $error))) {
					echo DevblocksPlatform::strEscapeHtml($error);
					return;
				}
				
				if($cache_ttl) {
					if($owner_acl_uses != CerberusContexts::getOwnerAclUses())
						$cache_key = $worker_cache_key;
					
					$cache->save($results, $cache_key, [], $cache_ttl);
				}
			}
			
			if(!is_string($results))
				$results = json_encode($results);
			
			$dict->set('json', $results);
			
		} catch(Exception_DevblocksValidationError $e) {
			$results = ['_status' => false, '_error' => $e->getMessage() ];
			
		} catch(Exception $e) {
			$results = ['_status' => false];
		}
		
		if(empty($template))
			return;
		
		$html = $tpl_builder->build($template, $dict);
		
		echo $html;
	}
	
	function renderConfig(Model_ProfileWidget $model) {
		$tpl = DevblocksPlatform::services()->template();
		$tpl->assign('widget', $model);
		$tpl->display('devblocks:cerberusweb.core::internal/profiles/widgets/visualization/config.tpl');
	}
	
	function invokeConfig($action, Model_ProfileWidget $model) {
		return false;
	}
	
	function saveConfig(array $fields, $id=null, &$error=null) {
		// Cached results are keyed on the rendered query, so a changed query won't use stale results
		return true;
	}
}