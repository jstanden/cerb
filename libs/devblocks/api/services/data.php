<?php
abstract class _DevblocksDataProvider {
	abstract function getSuggestions($type, array $params=[]);
	abstract function getData($query, $chart_fields, &$error=null, array $options=[]);
	
	/**
	 * (ACL) Only count, aggregate, and page group-scoped records the active worker can read.
	 * Call after the caller's query is applied so it can't be overridden.
	 */
	protected function _addGroupAclParam(C4_AbstractView $view, string $context) : void {
		if(($param = CerberusContexts::getGroupAclParamForWorker($context, CerberusApplication::getActiveWorker())))
			$view->addParam($param, 'tmp_worker_acl');
	}
	
	/**
	 * (ACL) Record dimension labels are shown to everyone, but any other field of the record
	 * requires the active worker (and any scoped actor) to be able to read it.
	 */
	protected function _filterRecordModelsForLabel(?string $record_type, array $models, string $record_label) : array {
		if(!$models || !$record_type || '_label' == $record_label)
			return $models;
		
		// Results now depend on the viewer, so they're only cached for them
		CerberusContexts::markOwnerAclUsed();
		
		if(!($context_ext = Extension_DevblocksContext::getByAlias($record_type, false)))
			return [];
		
		if(($active_worker = CerberusApplication::getActiveWorker()) && !$active_worker->is_superuser)
			$models = CerberusContexts::filterModelsByActorReadable($context_ext->class, $models, $active_worker);
		
		if(($acl_actor = CerberusContexts::getGroupAclActor()))
			$models = CerberusContexts::filterModelsByActorReadable($context_ext->class, $models, $acl_actor);
		
		return $models;
	}
}

class _DevblocksDataService {
	static $instance = null;
	
	private function __construct() {
		// We lazy load the connections
	}
	
	static function getInstance() {
		if(null == self::$instance) {
			self::$instance = new _DevblocksDataService();
		}
		
		return self::$instance;
	}
	
	function getTypeMeta($type, $params) {
		switch($type) {
			case 'automation.invoke':
				$provider = new _DevblocksDataProviderAutomationInvoke();
				return $provider->getSuggestions($type, $params);
			
			case 'attachment.manifest':
				$provider = new _DevblocksDataProviderAttachmentManifest();
				return $provider->getSuggestions($type, $params);
			
			case 'autocomplete.completions':
				$provider = new _DevblocksDataProviderAutocompleteCompletions();
				return $provider->getSuggestions($type, $params);
			
			case 'calendar.availability':
				$provider = new _DevblocksDataProviderCalendarAvailability();
				return $provider->getSuggestions($type, $params);

			case 'calendar.events':
				$provider = new _DevblocksDataProviderCalendarEvents();
				return $provider->getSuggestions($type, $params);

			case 'classifier.prediction':
				$provider = new _DevblocksDataProviderClassifierPrediction();
				return $provider->getSuggestions($type, $params);
			
			case 'data.query.types':
				$provider = new _DevblocksDataProviderDataQueryTypes();
				return $provider->getSuggestions($type, $params);
			
			case 'metrics.subtotals':
				$provider = new _DevblocksDataProviderMetricsSubtotals();
				return $provider->getSuggestions($type, $params);

			case 'metrics.timeseries':
				$provider = new _DevblocksDataProviderMetricsTimeseries();
				return $provider->getSuggestions($type, $params);

			case 'worklist.records':
				$provider = new _DevblocksDataProviderWorklistRecords();
				return $provider->getSuggestions($type, $params);
				
			case 'worklist.subtotals':
				$provider = new _DevblocksDataProviderWorklistSubtotals();
				return $provider->getSuggestions($type, $params);
				
			case 'worklist.series':
				$provider = new _DevblocksDataProviderWorklistSeries();
				return $provider->getSuggestions($type, $params);
				
			case 'worklist.metrics':
				$provider = new _DevblocksDataProviderWorklistMetrics();
				return $provider->getSuggestions($type, $params);
				
			case 'worklist.xy':
				$provider = new _DevblocksDataProviderWorklistXy();
				return $provider->getSuggestions($type, $params);
				
			case 'worklist.geo.points':
				$provider = new _DevblocksDataProviderWorklistGeoPoints();
				return $provider->getSuggestions($type, $params);
				
			case 'gpg.keyinfo':
				$provider = new _DevblocksDataProviderGpgKeyInfo();
				return $provider->getSuggestions($type, $params);
				
			case 'platform.extension.points':
				$provider = new _DevblocksDataProviderPlatformExtensionPoints();
				return $provider->getSuggestions($type, $params);
				
			case 'platform.extensions':
				$provider = new _DevblocksDataProviderPlatformExtensions();
				return $provider->getSuggestions($type, $params);
				
			case 'record.fields':
				$provider = new _DevblocksDataProviderRecordFields();
				return $provider->getSuggestions($type, $params);
				
			case 'record.filters':
				$provider = new _DevblocksDataProviderRecordFilters();
				return $provider->getSuggestions($type, $params);
				
			case 'record.types':
				$provider = new _DevblocksDataProviderRecordTypes();
				return $provider->getSuggestions($type, $params);
				
			case 'sample.geo.points':
				$provider = new _DevblocksDataProviderSampleGeoPoints();
				return $provider->getSuggestions($type, $params);
				
			case 'sample.records':
				$provider = new _DevblocksDataProviderSampleRecords();
				return $provider->getSuggestions($type, $params);
				
			case 'sample.timeseries':
				$provider = new _DevblocksDataProviderSampleTimeSeries();
				return $provider->getSuggestions($type, $params);
				
			case 'sample.xy':
				$provider = new _DevblocksDataProviderSampleXy();
				return $provider->getSuggestions($type, $params);
				
			case 'usage.behaviors':
				if(!DevblocksPlatform::isPluginEnabled('cerb.behaviors.legacy'))
					return [];
				
				$provider = new _DevblocksDataProviderUsageBotBehaviors();
				return $provider->getSuggestions($type, $params);
			
			case 'ui.icons':
				$provider = new _DevblocksDataProviderUiIcons();
				return $provider->getSuggestions($type, $params);
				
			case 'usage.snippets':
				$provider = new _DevblocksDataProviderUsageSnippets();
				return $provider->getSuggestions($type, $params);
			
			default:
				if(
					DevblocksPlatform::isPluginEnabled('cerb.behaviors.legacy')
					&& DevblocksPlatform::strStartsWith($type, 'behavior.')
				) {
					$provider = new _DevblocksDataProviderBotBehavior();
					return $provider->getSuggestions($type, $params);
				}
				break;
		}
		
		return [];
	}
	
	function getTypes() {
		$types = [
			[
				'name' => 'automation.invoke',
				'description' => 'Invoke an automation for custom data queries',
				'docs_url' => 'https://cerb.ai/docs/data-queries/automation/invoke/',
			],
			[
				'name' => 'attachment.manifest',
				'description' => 'Read and filter file contents from archives',
				'docs_url' => 'https://cerb.ai/docs/data-queries/attachment/manifest/',
			],
			[
				'name' => 'autocomplete.completions',
				'description' => 'Autocomplete completions for a schema',
				'docs_url' => 'https://cerb.ai/docs/data-queries/autocomplete/completions/',
			],
			[
				'name' => 'calendar.availability',
				'description' => 'Combined availability from calendars',
				'docs_url' => 'https://cerb.ai/docs/data-queries/calendar/availability/',
			],
			[
				'name' => 'calendar.events',
				'description' => 'Get events and recurring events from calendars',
				'docs_url' => 'https://cerb.ai/docs/data-queries/calendar/events/',
			],
			[
				'name' => 'classifier.prediction',
				'description' => 'Predict classification for text with a classifier',
				'docs_url' => 'https://cerb.ai/docs/data-queries/classifier/prediction/',
			],
			[
				'name' => 'data.query.types',
				'description' => 'Get metadata for data query types',
				'docs_url' => 'https://cerb.ai/docs/data-queries/data/query-types/',
			],
			[
				'name' => 'gpg.keyinfo',
				'description' => 'Get info for a PGP public key',
				'docs_url' => 'https://cerb.ai/docs/data-queries/gpg/keyinfo/',
			],
			[
				'name' => 'metrics.subtotals',
				'description' => 'Flat metric subtotals by dimension over a range (no binning or gap-fill)',
				'docs_url' => 'https://cerb.ai/docs/data-queries/metrics/subtotals/',
			],
			[
				'name' => 'metrics.timeseries',
				'description' => 'Chart and aggregate time-based metrics',
				'docs_url' => 'https://cerb.ai/docs/data-queries/metrics/timeseries/',
			],
			[
				'name' => 'platform.extensions',
				'description' => 'Filterable and pageable list of plugin extensions for a given hook',
				'docs_url' => 'https://cerb.ai/docs/data-queries/platform/extensions/',
			],
			[
				'name' => 'platform.extension.points',
				'description' => 'Filterable and pageable list of plugin extensions hooks',
				'docs_url' => 'https://cerb.ai/docs/data-queries/platform/extension-points/',
			],
			[
				'name' => 'record.fields',
				'description' => 'Filterable and pageable list of fields from a record type',
				'docs_url' => 'https://cerb.ai/docs/data-queries/record/fields/',
			],
			[
				'name' => 'record.filters',
				'description' => 'Filterable and pageable list of search query filters from a record type',
				'docs_url' => 'https://cerb.ai/docs/data-queries/record/filters/',
			],
			[
				'name' => 'record.types',
				'description' => 'Filterable and pageable list of record types',
				'docs_url' => 'https://cerb.ai/docs/data-queries/record/types/',
			],
			[
				'name' => 'sample.geo.points',
				'description' => 'Simulated GeoJSON data',
				'docs_url' => 'https://cerb.ai/docs/data-queries/sample/geopoints/',
			],
			[
				'name' => 'sample.records',
				'description' => 'Simulated record dictionaries data',
				'docs_url' => 'https://cerb.ai/docs/data-queries/sample/records/',
			],
			[
				'name' => 'sample.timeseries',
				'description' => 'Simulated time-series data',
				'docs_url' => 'https://cerb.ai/docs/data-queries/sample/timeseries/',
			],
			[
				'name' => 'sample.xy',
				'description' => 'Simulated X/Y data for scatterplots',
				'docs_url' => 'https://cerb.ai/docs/data-queries/sample/xy/',
			],
			[
				'name' => 'ui.icons',
				'description' => 'Filterable and pageable list of icons',
				'docs_url' => 'https://cerb.ai/docs/data-queries/ui/icons/',
			],
			[
				'name' => 'usage.snippets',
				'description' => 'Historical usage data for snippets',
				'docs_url' => 'https://cerb.ai/docs/data-queries/usage/snippets/',
			],
			[
				'name' => 'worklist.geo.points',
				'description' => 'Geolocation data from worklist records',
				'docs_url' => 'https://cerb.ai/docs/data-queries/worklist/geopoints/',
			],
			[
				'name' => 'worklist.metrics',
				'description' => 'Computed metrics based on worklist data',
				'docs_url' => 'https://cerb.ai/docs/data-queries/worklist/metrics/',
			],
			[
				'name' => 'worklist.records',
				'description' => 'Record dictionaries with a search query',
				'docs_url' => 'https://cerb.ai/docs/data-queries/worklist/records/',
			],
			[
				'name' => 'worklist.series',
				'description' => 'Series-based data from any worklist',
				'docs_url' => 'https://cerb.ai/docs/data-queries/worklist/series/',
			],
			[
				'name' => 'worklist.subtotals',
				'description' => 'Aggregations on worklist record fields',
				'docs_url' => 'https://cerb.ai/docs/data-queries/worklist/subtotals/',
			],
			[
				'name' => 'worklist.xy',
				'description' => 'Compute clusters of two dimensional data from records',
				'docs_url' => 'https://cerb.ai/docs/data-queries/worklist/xy/',
			],
		];
		
		if(DevblocksPlatform::isPluginEnabled('cerb.behaviors.legacy')) {
			$types[] = [
				'name' => 'usage.behaviors',
				'description' => 'Historical usage data for bot behaviors',
				'docs_url' => 'https://cerb.ai/docs/data-queries/usage/bot-behaviors/',
			];
			
			$behaviors = DAO_TriggerEvent::getByEvent(Event_DataQueryDatasource::ID);
			foreach($behaviors as $behavior) {
				if(!($alias = ($behavior->event_params['alias'] ?? '')))
					continue;
				
				$types[] = [
					'name' => 'behavior.' . $alias,
					'description' => $behavior->title ?? '',
				];
			}
		}
		
		$types = array_combine(
			array_column($types, 'name'),
			$types
		);
		
		DevblocksPlatform::sortObjects($types, '[name]', true);
		
		return $types;
	}
	
	function executeQuery($query, array $bindings=[], &$error=null, $cache_secs=0) {
		// (ACL) Inside a privileged author's widget, stats aren't limited to the viewer's groups
		return CerberusContexts::runStatsWithAuthorAcl(function() use ($query, $bindings, &$error, $cache_secs) {
			return $this->_executeQuery($query, $bindings, $error, $cache_secs);
		});
	}
	
	private function _executeQuery($query, array $bindings=[], &$error=null, $cache_secs=0) {
		if(!is_string($query)) {
			$error = "The data query must be a string.";
			return false;
		}
		
		$cache = DevblocksPlatform::services()->cache();
		
		// Bindings fill ${placeholders} in the query (e.g. a card's record, or a viewer's dashboard
		// prompts), so they're part of what makes results unique. Only key on them when used.
		$bindings_key = '';
		
		if($bindings && preg_match('/\$#?\{/', $query)) {
			// If they can't be hashed, don't risk sharing results between different bindings
			if(false === ($bindings_json = json_encode($bindings, JSON_PARTIAL_OUTPUT_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE))) {
				$cache_secs = 0;
			} else {
				$bindings_key = sha1($bindings_json);
			}
		}
		
		// (ACL) Results can differ by the viewer's readable groups, so never share them across scopes
		$cache_key = 'data_query_' . sha1($query . '|' . $bindings_key . '|' . CerberusContexts::getGroupAclCacheScope());
		
		// (ACL) Results that depend on the viewer's readable owners are only cached for that worker
		$owner_acl_uses = CerberusContexts::getOwnerAclUses();
		$worker_cache_key = $cache_key . ':worker:' . intval(CerberusApplication::getActiveWorker()?->id);
		
		if($cache_secs) {
			foreach([$cache_key, $worker_cache_key] as $load_key) {
				if(
					($results = $cache->load($load_key))
					&& is_array($results)
					&& array_key_exists('results', $results)
				) {
					// If our caller is also caching, let them know too
					if($load_key == $worker_cache_key)
						CerberusContexts::markOwnerAclUsed();
					
					return $results['results'];
				}
			}
		}
		
		$chart_fields = CerbQuickSearchLexer::getFieldsFromQuery($query, $bindings);
		
		if(!($type_field = CerbQuickSearchLexer::getFieldByKey('type', $chart_fields))) {
			$error = "A data query 'type:' is required.";
			return false;
		}
		
		$oper = $chart_type = null;
		
		CerbQuickSearchLexer::getOperStringFromTokens($type_field->tokens, $oper, $chart_type);
		
		switch($chart_type) {
			case 'automation.invoke':
				$provider = new _DevblocksDataProviderAutomationInvoke();
				
				if(false === ($results = $provider->getData($query, $chart_fields, $error)))
					return false;

				break;
				
			case 'attachment.manifest':
				$provider = new _DevblocksDataProviderAttachmentManifest();
				
				if(false === ($results = $provider->getData($query, $chart_fields, $error)))
					return false;
				
				break;

			case 'autocomplete.completions':
				$provider = new _DevblocksDataProviderAutocompleteCompletions();
				
				if(false === ($results = $provider->getData($query, $chart_fields, $error)))
					return false;
				
				break;

			case 'calendar.availability':
				$provider = new _DevblocksDataProviderCalendarAvailability();
				
				if(false === ($results = $provider->getData($query, $chart_fields, $error)))
					return false;
				
				break;
				
			case 'calendar.events':
				$provider = new _DevblocksDataProviderCalendarEvents();
				
				if(false === ($results = $provider->getData($query, $chart_fields, $error)))
					return false;
				
				break;
				
			case 'classifier.prediction':
				$provider = new _DevblocksDataProviderClassifierPrediction();
				
				if(false === ($results = $provider->getData($query, $chart_fields, $error)))
					return false;
				
				break;
				
			case 'data.query.types':
				$provider = new _DevblocksDataProviderDataQueryTypes();
				
				if(false === ($results = $provider->getData($query, $chart_fields, $error)))
					return false;
				
				break;
				
			case 'metrics.subtotals':
				$provider = new _DevblocksDataProviderMetricsSubtotals();

				if(false === ($results = $provider->getData($query, $chart_fields, $error)))
					return false;

				break;
				
			case 'metrics.timeseries':
				$provider = new _DevblocksDataProviderMetricsTimeseries();

				if(false === ($results = $provider->getData($query, $chart_fields, $error)))
					return false;

				break;

			case 'gpg.keyinfo':
				$provider = new _DevblocksDataProviderGpgKeyInfo();
				
				if(false === ($results = $provider->getData($query, $chart_fields, $error)))
					return false;
				
				break;
				
			case 'platform.extension.points':
				$provider = new _DevblocksDataProviderPlatformExtensionPoints();
				
				if(false === ($results = $provider->getData($query, $chart_fields, $error)))
					return false;
				
				break;
				
			case 'platform.extensions':
				$provider = new _DevblocksDataProviderPlatformExtensions();
				
				if(false === ($results = $provider->getData($query, $chart_fields, $error)))
					return false;
				
				break;
				
			case 'record.fields':
				$provider = new _DevblocksDataProviderRecordFields();
				
				if(false === ($results = $provider->getData($query, $chart_fields, $error)))
					return false;
				
				break;
				
			case 'record.filters':
				$provider = new _DevblocksDataProviderRecordFilters();
				
				if(false === ($results = $provider->getData($query, $chart_fields, $error)))
					return false;
				
				break;
				
			case 'record.types':
				$provider = new _DevblocksDataProviderRecordTypes();
				
				if(false === ($results = $provider->getData($query, $chart_fields, $error)))
					return false;
				
				break;
				
			case 'sample.geo.points':
				$provider = new _DevblocksDataProviderSampleGeoPoints();
				
				if(false === ($results = $provider->getData($query, $chart_fields, $error)))
					return false;
				
				break;
				
			case 'sample.records':
				$provider = new _DevblocksDataProviderSampleRecords();
				
				if(false === ($results = $provider->getData($query, $chart_fields, $error)))
					return false;
				
				break;
				
			case 'sample.timeseries':
				$provider = new _DevblocksDataProviderSampleTimeSeries();
				
				if(false === ($results = $provider->getData($query, $chart_fields, $error)))
					return false;
				
				break;
				
			case 'sample.xy':
				$provider = new _DevblocksDataProviderSampleXy();
				
				if(false === ($results = $provider->getData($query, $chart_fields, $error)))
					return false;
				
				break;
			
			case 'ui.icons':
				$provider = new _DevblocksDataProviderUiIcons();
				
				if(false === ($results = $provider->getData($query, $chart_fields, $error)))
					return false;
				
				break;

			case 'usage.behaviors':
				if(!DevblocksPlatform::isPluginEnabled('cerb.behaviors.legacy'))
					return false;
				
				$provider = new _DevblocksDataProviderUsageBotBehaviors();
				
				if(false === ($results = $provider->getData($query, $chart_fields, $error)))
					return false;
				
				break;
				
			case 'usage.snippets':
				$provider = new _DevblocksDataProviderUsageSnippets();
				
				if(false === ($results = $provider->getData($query, $chart_fields, $error)))
					return false;
				
				break;
				
			case 'worklist.geo.points':
				$provider = new _DevblocksDataProviderWorklistGeoPoints();
				
				if(false === ($results = $provider->getData($query, $chart_fields, $error)))
					return false;
				
				break;
				
			case 'worklist.metrics':
				$provider = new _DevblocksDataProviderWorklistMetrics();
				
				if(false === ($results = $provider->getData($query, $chart_fields, $error)))
					return false;
				
				break;
				
			case 'worklist.records':
				$provider = new _DevblocksDataProviderWorklistRecords();
				
				if(false === ($results = $provider->getData($query, $chart_fields, $error)))
					return false;
				
				break;
				
			case 'worklist.series':
				$provider = new _DevblocksDataProviderWorklistSeries();
				
				if(false === ($results = $provider->getData($query, $chart_fields, $error)))
					return false;
				
				break;
				
			case 'worklist.subtotals':
				$provider = new _DevblocksDataProviderWorklistSubtotals();
				
				if(false === ($results = $provider->getData($query, $chart_fields, $error)))
					return false;
				
				break;
				
			case 'worklist.xy':
				$provider = new _DevblocksDataProviderWorklistXy();
				
				if(false === ($results = $provider->getData($query, $chart_fields, $error)))
					return false;
				
				break;
				
			default:
				if(DevblocksPlatform::strStartsWith($chart_type, 'behavior.')) {
					$behavior_alias = substr($chart_type, 9);
					$provider = new _DevblocksDataProviderBotBehavior();
					
					if(false === ($results = $provider->getData($query, $chart_fields, $error, ['behavior_alias' => $behavior_alias])))
						return false;
					
					break;
				}
				
				$error = sprintf("'%s' is not a known data query type.", $chart_type);
				return false;
		}
		
		if($cache_secs) {
			if($owner_acl_uses != CerberusContexts::getOwnerAclUses())
				$cache_key = $worker_cache_key;
			
			$cache->save(['results' => $results], $cache_key, [], $cache_secs);
		}
		
		return $results;
	}
	
	public function parseQuery($query) {
		$oper = $query_type = null;
		$query_fields = CerbQuickSearchLexer::getFieldsFromQuery($query);
		
		if(false != ($type_field = CerbQuickSearchLexer::getFieldByKey('type', $query_fields)))
			CerbQuickSearchLexer::getOperStringFromTokens($type_field->tokens, $oper, $query_type);
		
		return [
			'type' => $query_type,
		];
	}
	
	public function generatePaging($data, $total, $limit, $page) {
		$paging = [
			'page' => [
				'of' => intval(ceil($total / $limit)),
				'rows' => [
					'of' => intval($total),
					'count' => count($data),
					'limit' => intval($limit),
				],
			]
		];
		
		$paging['page']['index'] = DevblocksPlatform::intClamp($page, 0, PHP_INT_MAX);
		
		$paging['page']['rows']['from'] = $paging['page']['index'] * $paging['page']['rows']['limit'] + 1;
		$paging['page']['rows']['to'] = min($paging['page']['rows']['from']+$paging['page']['rows']['limit'] - 1, $paging['page']['rows']['of']);
		
		if($paging['page']['rows']['from'] > $paging['page']['rows']['of']) {
			$paging['page']['rows']['from'] = 0;
			$paging['page']['rows']['to'] = 0;
		}
		
		if($paging['page']['index'] - 1 >= 0) {
			$paging['page']['prev'] = $paging['page']['index'] - 1;
			$paging['page']['first'] = 0;
		}
		
		if($paging['page']['index'] + 1 < $paging['page']['of']) {
			$paging['page']['next'] = $paging['page']['index'] + 1;
			$paging['page']['last'] = $paging['page']['of']-1;
		}
		
		return $paging;
	}
}