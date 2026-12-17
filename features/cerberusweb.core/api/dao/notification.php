<?php
/***********************************************************************
| Cerb(tm) developed by Webgroup Media, LLC.
|-----------------------------------------------------------------------
| All source code & content (c) Copyright 2002-2026, Webgroup Media LLC
|   unless specifically noted otherwise.
|
| This source code is released under the Cerberus Public License.
| The latest version of this license can be found here:
| http://cerb.ai/license
|
| By using this software, you acknowledge having read this license
| and agree to be bound thereby.
| ______________________________________________________________________
|	http://cerb.ai	    http://webgroup.media
***********************************************************************/

class DAO_Notification extends Cerb_ORMHelper {
	const ACTIVITY_POINT = 'activity_point';
	const CONTEXT = 'context';
	const CONTEXT_ID = 'context_id';
	const CREATED_DATE = 'created_date';
	const ENTRY_JSON = 'entry_json';
	const ID = 'id';
	const IS_READ = 'is_read';
	const WORKER_ID = 'worker_id';
	
	const CACHE_COUNT_PREFIX = 'notification_count_';
	
	private function __construct() {}

	static function getFields() {
		$validation = DevblocksPlatform::services()->validation();
		
		// varchar(255)
		$validation
			->addField(self::ACTIVITY_POINT)
			->string()
			->setRequired(true)
			->setMaxLength(255)
			;
		// varchar(255)
		$validation
			->addField(self::CONTEXT)
			->context()
			;
		// int(10) unsigned
		$validation
			->addField(self::CONTEXT_ID)
			->id()
			;
		// int(10) unsigned
		$validation
			->addField(self::CREATED_DATE)
			->timestamp()
			;
		// text
		$validation
			->addField(self::ENTRY_JSON)
			->string()
			->setMaxLength(65535)
			->setRequired(true)
			;
		// int(10) unsigned
		$validation
			->addField(self::ID)
			->id()
			->setEditable(false)
			;
		// tinyint(1) unsigned
		$validation
			->addField(self::IS_READ)
			->bit()
			;
		// int(10) unsigned
		$validation
			->addField(self::WORKER_ID)
			->id()
			->setRequired(true)
			->addValidator($validation->validators()->contextId(CerberusContexts::CONTEXT_WORKER))
			;
		$validation
			->addField('_fieldsets')
			->string()
			->setMaxLength(65535)
			;
		$validation
			->addField('_links')
			->string()
			->setMaxLength(65535)
			;
			
		return $validation->getFields();
	}
	
	static function create($fields) {
		$db = DevblocksPlatform::services()->database();
		
		if(!isset($fields[DAO_Notification::CREATED_DATE]))
			$fields[DAO_Notification::CREATED_DATE] = time();
		
		$sql = sprintf("INSERT INTO notification () ".
			"VALUES ()"
		);
		$db->ExecuteMaster($sql);
		$id = $db->LastInsertId();
		
		CerberusContexts::checkpointCreations(CerberusContexts::CONTEXT_NOTIFICATION, $id);
		
		self::update($id, $fields);
		
		return $id;
	}
	
	static function update($ids, $fields, $check_deltas=true) {
		if(!is_array($ids)) $ids = [$ids];
		$ids = DevblocksPlatform::sanitizeArray($ids, 'int');
		
		$context = CerberusContexts::CONTEXT_NOTIFICATION;
		self::_updateAbstract($context, $ids, $fields);
		
		// Make a diff for the requested objects in batches
		
		$chunks = array_chunk($ids, 100, true);
		while($batch_ids = array_shift($chunks)) {
			if(empty($batch_ids))
				continue;

			// Send events
			if($check_deltas) {
				CerberusContexts::checkpointChanges(CerberusContexts::CONTEXT_NOTIFICATION, $batch_ids);
			}

			// Make changes
			parent::_update($batch_ids, 'notification', $fields);
			
			// Send events
			if($check_deltas) {
				// Log the context update
				DevblocksPlatform::markContextChanged(CerberusContexts::CONTEXT_NOTIFICATION, $batch_ids);
			}
		}
		
		if(DevblocksPlatform::isPluginEnabled('cerb.behaviors.legacy')) {
			// If a worker was provided
			if (isset($fields[self::WORKER_ID])) {
				// Invalidate the worker notification count cache
				self::clearCountCache($fields[self::WORKER_ID]);
				
				if (is_array($ids))
					foreach ($ids as $id)
						Event_NotificationReceivedByWorker::trigger($id, $fields[self::WORKER_ID]);
			}
		}
	}
	
	static function updateWhere($fields, $where) {
		parent::_updateWhere('notification', $fields, $where);
	}
	
	static public function onBeforeUpdateByActor($actor, &$fields, $id=null, &$error=null) {
		$context = CerberusContexts::CONTEXT_NOTIFICATION;
		
		if(!self::_onBeforeUpdateByActorCheckContextPrivs($actor, $context, $id, $error))
			return false;
		
		if(!$id && !isset($fields[self::WORKER_ID])) {
			$error = "A 'worker_id' is required.";
			return false;
		}
		
		if(isset($fields[self::WORKER_ID])) {
			@$worker_id = $fields[self::WORKER_ID];
			
			if(!$worker_id) {
				$error = "Invalid 'worker_id' value.";
				return false;
			}
			
			if(!CerberusContexts::isOwnableBy(CerberusContexts::CONTEXT_WORKER, $worker_id, $actor)) {
				$error = "You do not have permission to create notifications for this worker.";
				return false;
			}
		}
		
		return true;
	}
	
	/**
	 * @param Model_ContextBulkUpdate $update
	 * @return boolean
	 */
	static function bulkUpdate(Model_ContextBulkUpdate $update) {
		$do = $update->actions;
		$ids = $update->context_ids;

		// Make sure we have actions
		if(empty($ids) || empty($do))
			return false;
		
		
		$change_fields = [];
		$custom_fields = [];

		if(is_array($do))
		foreach($do as $k => $v) {
			switch($k) {
				case 'is_read':
					$change_fields[DAO_Notification::IS_READ] = (1==intval($v)) ? 1 : 0;
					break;
					
				default:
					// Custom fields
					if(DevblocksPlatform::strStartsWith($k, 'cf_')) {
						$custom_fields[substr($k,3)] = $v;
					}
			}
		}
		
		CerberusContexts::checkpointChanges(CerberusContexts::CONTEXT_NOTIFICATION, $ids);
		
		if(!empty($change_fields))
			DAO_Notification::update($ids, $change_fields, false);
		
		// Custom Fields
		if(!empty($custom_fields))
			C4_AbstractView::_doBulkSetCustomFields(CerberusContexts::CONTEXT_NOTIFICATION, $custom_fields, $ids);
		
		if(isset($change_fields[DAO_Notification::IS_READ]))
			if(null != ($active_worker = CerberusApplication::getActiveWorker()))
				DAO_Notification::clearCountCache($active_worker->id);
		
		DevblocksPlatform::markContextChanged(CerberusContexts::CONTEXT_NOTIFICATION, $ids);
		
		return true;
	}
	
	/**
	 * @param string $where
	 * @return Model_Notification[]
	 */
	static function getWhere($where=null, $sortBy=null, $sortAsc=true, $limit=null) {
		$db = DevblocksPlatform::services()->database();
		
		list($where_sql, $sort_sql, $limit_sql) = self::_getWhereSQL($where, $sortBy, $sortAsc, $limit);
		
		// SQL
		$sql = "SELECT id, context, context_id, created_date, worker_id, is_read, activity_point, entry_json ".
			"FROM notification ".
			$where_sql.
			$sort_sql.
			$limit_sql
		;
		$rs = $db->QueryReader($sql);

		$objects = self::_getObjectsFromResult($rs);

		return $objects;
	}

	/**
	 * @param integer $id
	 * @return Model_Notification	 */
	static function get($id) {
		if(empty($id))
			return null;
		
		$objects = self::getWhere(sprintf("%s = %d",
			self::ID,
			$id
		));
		
		if(array_key_exists($id, $objects))
			return $objects[$id];
		
		return null;
	}
	
	static function getUnreadByContextsAndWorker($context_tuples, $worker_id=0, $mark_read=false) {
		$count = self::getUnreadCountByWorker($worker_id);
		
		if(empty($count))
			return [];
		
		$db = DevblocksPlatform::services()->database();
		
		$contexts = [];
		
		if(is_array($context_tuples))
		foreach($context_tuples as $context_tuple) {
			list($context, $context_id) = array_pad($context_tuple, 2, null);
			
			if(empty($context))
				continue;
			
			$contexts[] = sprintf("(%s = %s AND %s = %d)",
				self::CONTEXT,
				$db->qstr($context),
				self::CONTEXT_ID,
				$context_id
			);
			
			switch($context) {
				// Include messages on tickets
				case CerberusContexts::CONTEXT_TICKET:
					$messages = DAO_Message::getMessagesByTicket($context_id);
					
					if(empty($messages))
						break;
					
					$contexts[] = sprintf("(%s = %s AND %s IN (%s))",
						self::CONTEXT,
						$db->qstr(CerberusContexts::CONTEXT_MESSAGE),
						self::CONTEXT_ID,
						implode(',', DevblocksPlatform::sanitizeArray(array_keys($messages), 'int'))
					);
					break;
			}
		}
		
		if(empty($contexts))
			return [];
		
		$notifications = self::getWhere(
			sprintf("(%s) AND %s = %d %s",
				implode(' OR ', $contexts),
				DAO_Notification::IS_READ,
				0,
				($worker_id ? sprintf(" AND %s = %d", DAO_Notification::WORKER_ID, $worker_id) : '')
			),
			self::CREATED_DATE,
			false
		);
		
		// Auto mark-read?
		if($mark_read && $worker_id && !empty($notifications)) {
			DAO_Notification::update(array_keys($notifications), array(
				DAO_Notification::IS_READ => 1,
			));
			
			self::clearCountCache($worker_id);
		}
		
		return $notifications;
	}
	
	static function getUnreadByContextAndWorker($context, $context_id, $worker_id=0, $mark_read=false) {
		$context_tuples = array(
			array($context, $context_id),
		);
		
		return self::getUnreadByContextsAndWorker($context_tuples, $worker_id, $mark_read);
	}
	
	static function getUnreadCountByWorker($worker_id) {
		$db = DevblocksPlatform::services()->database();
		$cache = DevblocksPlatform::services()->cache();
		
		if(null === ($count = $cache->load(self::CACHE_COUNT_PREFIX.$worker_id))) {
			$sql = sprintf("SELECT count(*) ".
				"FROM notification ".
				"WHERE worker_id = %d ".
				"AND is_read = 0",
				$worker_id
			);
			
			if(false === ($count = intval($db->GetOneReader($sql))))
				return false;
			
			$cache->save($count, self::CACHE_COUNT_PREFIX.$worker_id);
		}
		
		return intval($count);
	}
	
	/**
	 * @param mysqli_result|false $rs
	 * @return Model_Notification[]
	 */
	static private function _getObjectsFromResult($rs) {
		$objects = [];
		
		if(!($rs instanceof mysqli_result))
			return false;

		while($row = mysqli_fetch_assoc($rs)) {
			$object = new Model_Notification();
			$object->id = intval($row['id']);
			$object->context = $row['context'];
			$object->context_id = intval($row['context_id']);
			$object->created_date = intval($row['created_date']);
			$object->worker_id = intval($row['worker_id']);
			$object->is_read = intval($row['is_read']);
			$object->activity_point = $row['activity_point'];
			$object->entry = [];
			
			if(($entry = json_decode($row['entry_json'] ?? '', true)) && is_array($entry))
				$object->entry = $entry;
			
			$objects[$object->id] = $object;
		}
		
		mysqli_free_result($rs);
		
		return $objects;
	}
	
	static function delete($ids) {
		$db = DevblocksPlatform::services()->database();
		
		if(!is_array($ids)) $ids = [$ids];
		$ids = DevblocksPlatform::sanitizeArray($ids, 'int', ['nonzero', 'unique']);
		
		if(empty($ids)) return false;
		
		$context = CerberusContexts::CONTEXT_NOTIFICATION;
		$ids_list = implode(',', self::qstrArray($ids));
		
		parent::_deleteAbstractBefore($context, $ids);
		
		$db->ExecuteMaster(sprintf("DELETE FROM notification WHERE id IN (%s)", $ids_list));
		
		parent::_deleteAbstractAfter($context, $ids);
		
		// Clear cache
		self::clearCountCache();
		return true;
	}
	
	static function deleteByContext($context, $context_ids) {
		if(!is_array($context_ids))
			$context_ids = array($context_ids);
		
		if(empty($context_ids))
			return;
		
		$context_ids = DevblocksPlatform::sanitizeArray($context_ids, 'int');
			
		$db = DevblocksPlatform::services()->database();
		
		$db->ExecuteMaster(sprintf("DELETE FROM notification WHERE context = %s AND context_id IN (%s) ",
			$db->qstr($context),
			implode(',', $context_ids)
		));
		
		// Clear cache
		
		self::clearCountCache();
		
		return true;
	}
	
	static function deleteByContextActivityAndWorker($context, $context_ids, $activity_point=null, $worker_ids=[]) {
		$db = DevblocksPlatform::services()->database();
		
		if(!is_array($context_ids))
			$context_ids = array($context_ids);

		if(!is_array($worker_ids))
			$worker_ids = array($worker_ids);
		
		if(empty($context_ids))
			return;
		
		// Sanitize inputs

		$context_ids = DevblocksPlatform::sanitizeArray($context_ids, 'int');
		$worker_ids = DevblocksPlatform::sanitizeArray($worker_ids, 'int');

		// Build where clause
		
		$wheres = [];
		
		if(!empty($activity_point)) {
			$wheres[] = sprintf("AND activity_point = %s",
				$db->qstr($activity_point)
			);
		}
		
		if(!empty($worker_ids)) {
			
			$wheres[] = sprintf("AND worker_id IN (%s)",
				implode(',', $worker_ids)
			);
		}
		
		// Delete notifications
		
		$sql = sprintf("DELETE FROM notification WHERE context = %s AND context_id IN (%s) ",
				$db->qstr($context),
				implode(',', $context_ids),
			)
			. implode(' ', $wheres)
		;
		
		$db->ExecuteMaster($sql);
		
		// Clear cache
		
		self::clearCountCache();
		
		return true;
	}

	static function maint() {
		$db = DevblocksPlatform::services()->database();
		$logger = DevblocksPlatform::services()->log();
		
		$purge_read_before_ts = strtotime('today -7 days');
		$purge_unread_before_ts = strtotime('today -6 months');
		
		$db->ExecuteMaster(sprintf("DELETE FROM notification WHERE is_read = 1 AND created_date < %d", $purge_read_before_ts));
		$logger->info('[Maint] Purged ' . $db->Affected_Rows() . ' read notification records.');
		
		$db->ExecuteMaster(sprintf("DELETE FROM notification WHERE is_read = 0 AND created_date < %d", $purge_unread_before_ts));
		$logger->info('[Maint] Purged ' . $db->Affected_Rows() . ' unread notification records.');
	}
	
	static function clearCountCache($worker_id=null) {
		$cache = DevblocksPlatform::services()->cache();
		
		$workers = [];
		
		// If we weren't given a worker, use all active workers
		if(is_null($worker_id)) {
			$workers = DAO_Worker::getAllActive();
			
		// Otherwise, if we were given a specific worker, just use them
		} else {
			
			if(false != ($worker = DAO_Worker::get($worker_id)))
				$workers = array($worker->id => $worker);
		}
		
		foreach($workers as $worker_id => $worker)
			$cache->remove(self::CACHE_COUNT_PREFIX.$worker_id);
	}

	public static function random() {
		return self::_getRandom('notification');
	}
	
	public static function getSearchQueryComponents($columns, $params, $sortBy=null, $sortAsc=null) {
		$fields = SearchFields_Notification::getFields();
		
		list(,$wheres) = parent::_parseSearchParams($params, [], 'SearchFields_Notification', $sortBy);
		
		$select_sql = sprintf('SELECT notification.id AS %s ',
			SearchFields_Notification::ID
		);

		$join_sql = "FROM notification ";
			
		$where_sql = "".
			(!empty($wheres) ? sprintf("WHERE %s ",implode(' AND ',$wheres)) : "WHERE 1 ");
		
		$sort_sql = self::_buildSortClause($sortBy, $sortAsc, $fields, $select_sql, 'SearchFields_Notification');

		$result = [
			'primary_table' => 'notification',
			'select' => $select_sql,
			'join' => $join_sql,
			'where' => $where_sql,
			'sort' => $sort_sql,
		];
		
		return $result;
	}
	
	/**
	 *
	 * @param DevblocksSearchCriteria[] $params
	 * @param integer $limit
	 * @param integer $page
	 * @param string $sortBy
	 * @param boolean $sortAsc
	 * @param boolean $withCounts
	 * @return array
	 * @throws Exception_DevblocksDatabaseQueryTimeout
	 */
	static function search($columns, $params, $limit=10, $page=0, $sortBy=null, $sortAsc=null, $withCounts=true) {
		// Build search queries
		$query_parts = self::getSearchQueryComponents($columns,$params,$sortBy,$sortAsc);

		$select_sql = $query_parts['select'];
		$join_sql = $query_parts['join'];
		$where_sql = $query_parts['where'];
		$sort_sql = $query_parts['sort'];
		
		$results = self::_searchWithTimeout(
			SearchFields_Notification::ID,
			$select_sql,
			$join_sql,
			$where_sql,
			$sort_sql,
			$page,
			$limit,
			$withCounts
		);
		
		$models = CerberusContexts::getModels(
			CerberusContexts::CONTEXT_NOTIFICATION,
			array_column(
				$results[0],
				SearchFields_Notification::ID
			)
		);
		
		foreach($results[0] as $id => $result) {
			if(null != ($model = $models[$id] ?? null)) { /* @var Model_Notification $model */
				$result[SearchFields_Notification::ID] = $model->id;
				$result[SearchFields_Notification::CONTEXT] = $model->context;
				$result[SearchFields_Notification::CONTEXT_ID] = $model->context_id;
				$result[SearchFields_Notification::CREATED_DATE] = $model->created_date;
				$result[SearchFields_Notification::WORKER_ID] = $model->worker_id;
				$result[SearchFields_Notification::IS_READ] = $model->is_read;
				$result[SearchFields_Notification::ACTIVITY_POINT] = $model->activity_point;
				$result[SearchFields_Notification::ENTRY_JSON] = json_encode($model->entry);
				
				$results[0][$id] = array_merge($result, $results[0][$id]);
			}
		}
		
		return $results;
	}
	
};

class SearchFields_Notification extends DevblocksSearchFields {
	// Worker Event
	const ID = 'we_id';
	const CONTEXT = 'we_context';
	const CONTEXT_ID = 'we_context_id';
	const CREATED_DATE = 'we_created_date';
	const WORKER_ID = 'we_worker_id';
	const IS_READ = 'we_is_read';
	const ACTIVITY_POINT = 'we_activity_point';
	const ENTRY_JSON = 'we_entry_json';
	
	const VIRTUAL_WORKER_SEARCH = '*_worker_search';
	
	static private $_fields = null;
	
	static function getTableName() : string {
		return 'notification';
	}
	
	static function getPrimaryKey() : string {
		return sprintf('%s.%s', self::getTableName(), DAO_Notification::ID);
	}
	
	static function getUpdatedKey() : string {
		return sprintf('%s.%s', self::getTableName(), DAO_Notification::CREATED_DATE);
	}

	static function getCustomFieldContextKeys() {
		return array(
			CerberusContexts::CONTEXT_NOTIFICATION => new DevblocksSearchFieldContextKeys('notification.id', self::ID),
			CerberusContexts::CONTEXT_WORKER => new DevblocksSearchFieldContextKeys('notification.worker_id', self::WORKER_ID),
		);
	}
	
	static function getWhereSQL(DevblocksSearchCriteria $param) {
		switch($param->field) {
			case self::VIRTUAL_WORKER_SEARCH:
				return self::_getWhereSQLFromVirtualSearchField($param, CerberusContexts::CONTEXT_WORKER, 'notification.worker_id');
			
			default:
				if(DevblocksPlatform::strStartsWith($param->field, 'cf_')) {
					return self::_getWhereSQLFromCustomFields($param);
				} else {
					if(null !== ($virtual_where_sql = self::_getWhereSQLForCommonVirtual($param, CerberusContexts::CONTEXT_NOTIFICATION, self::getPrimaryKey())))
						return $virtual_where_sql;
					
					return $param->getWhereSQL(self::getFields(), self::getPrimaryKey());
				}
		}
	}
	
	static function getFieldForSubtotalKey($key, $context, array $query_fields, array $search_fields, $primary_key) {
		switch($key) {
			case 'worker':
				$key = 'worker.id';
				break;
		}
		
		return parent::getFieldForSubtotalKey($key, $context, $query_fields, $search_fields, $primary_key);
	}
	
	static function getLabelsForKeyValues($key, $values) {
		switch($key) {
			case SearchFields_Notification::ACTIVITY_POINT:
				$strings = [];
				
				$activities = DevblocksPlatform::getActivityPointRegistry();
				$translate = DevblocksPlatform::getTranslationService();
				
				if(is_array($values))
				foreach($values as $v) {
					$string = $v;
					if(isset($activities[$v])) {
						$string_id = $activities[$v]['params']['label_key'] ?? null;
						if(!empty($string_id))
							$string = $translate->_($string_id);
					}
					
					$strings[$v] = $string;
				}
				return $strings;
				
			case SearchFields_Notification::ID:
				$models = DAO_Notification::getIds($values);
				$dicts = DevblocksDictionaryDelegate::getDictionariesFromModels($models, CerberusContexts::CONTEXT_NOTIFICATION);
				return array_column(DevblocksPlatform::objectsToArrays($dicts), '_label', 'id');
				
			case SearchFields_Notification::IS_READ:
				return parent::_getLabelsForKeyBooleanValues();
				
			case SearchFields_Notification::WORKER_ID:
				$models = DAO_Worker::getIds($values);
				$dicts = DevblocksDictionaryDelegate::getDictionariesFromModels($models, CerberusContexts::CONTEXT_WORKER);
				$label_map = array_column(DevblocksPlatform::objectsToArrays($dicts), '_label', 'id');
				if(in_array(0, $values))
					$label_map[0] = DevblocksPlatform::translate('common.nobody');
				return $label_map;
		}
		
		return parent::getLabelsForKeyValues($key, $values);
	}
	
	/**
	 * @return DevblocksSearchField[]
	 */
	static function getFields() {
		if(is_null(self::$_fields))
			self::$_fields = self::_getFields();
		
		return self::$_fields;
	}
	
	/**
	 * @return DevblocksSearchField[]
	 */
	static function _getFields() {
		$translate = DevblocksPlatform::getTranslationService();
		
		$columns = [
			self::ID => new DevblocksSearchField(self::ID, 'notification', 'id', $translate->_('common.id'), Model_CustomField::TYPE_NUMBER, true),
			self::CONTEXT => new DevblocksSearchField(self::CONTEXT, 'notification', 'context', null, Model_CustomField::TYPE_SINGLE_LINE, true),
			self::CONTEXT_ID => new DevblocksSearchField(self::CONTEXT_ID, 'notification', 'context_id', null, Model_CustomField::TYPE_NUMBER, true),
			self::CREATED_DATE => new DevblocksSearchField(self::CREATED_DATE, 'notification', 'created_date', $translate->_('common.created'), Model_CustomField::TYPE_DATE, true),
			self::WORKER_ID => new DevblocksSearchField(self::WORKER_ID, 'notification', 'worker_id', $translate->_('notification.worker_id'), Model_CustomField::TYPE_WORKER, true),
			self::IS_READ => new DevblocksSearchField(self::IS_READ, 'notification', 'is_read', $translate->_('notification.is_read'), Model_CustomField::TYPE_CHECKBOX, true),
			self::ACTIVITY_POINT => new DevblocksSearchField(self::ACTIVITY_POINT, 'notification', 'activity_point', $translate->_('dao.context_activity_log.activity_point'), Model_CustomField::TYPE_SINGLE_LINE, true),
			self::ENTRY_JSON => new DevblocksSearchField(self::ENTRY_JSON, 'notification', 'entry_json', null, Model_CustomField::TYPE_MULTI_LINE, true),
				
			self::VIRTUAL_WORKER_SEARCH => new DevblocksSearchField(self::VIRTUAL_WORKER_SEARCH, '*', 'worker_search', null, null, true),
		];
		
		// Virtual fields
		if(($virtual_columns = DevblocksSearchField::getVirtualFields(links: false, has_fieldset: false, watchers: false)))
			$columns = array_merge($columns, $virtual_columns);
		
		// Sort by label (translation-conscious)
		DevblocksPlatform::sortObjects($columns, 'db_label');

		return $columns;
	}
};

class Model_Notification extends DevblocksRecordModel {
	public $id;
	public $context;
	public $context_id;
	public $created_date;
	public $worker_id;
	public $is_read;
	public $activity_point;
	public $entry;
	
	function getEntry() : Model_ContextActivityLogEntry {
		return Model_ContextActivityLogEntry::new($this->activity_point, $this->entry);
	}
	
	public function getURL() {
		$url_writer = DevblocksPlatform::services()->url();
		
		$url = null;
		
		// Specific handling for comments on tickets
		if('comment.create' == $this->activity_point) {
			$ctx_ticket = Extension_DevblocksContext::get(CerberusContexts::CONTEXT_TICKET, true);
			
			if(array_key_exists('urls', $this->entry) && array_key_exists('common.commented', $this->entry['urls'])) {
				$ctx_parts = CerberusContexts::parseContextUrl($this->entry['urls']['common.commented']);
				
				if(array_key_exists('id', $ctx_parts)) {
					// Comment on a reply draft
					if($this->context == CerberusContexts::CONTEXT_DRAFT) {
						if(false != ($model = DAO_MailQueue::get($this->context_id))) {
							if($model->ticket_id) {
								$url = $ctx_ticket->profileGetUrl($model->ticket_id);
								$url .= '#comment' . $ctx_parts['id'];
							}
						}
						
					// Comment on a ticket message
					} else if($this->context == CerberusContexts::CONTEXT_MESSAGE) {
						if(false != ($model = DAO_Message::get($this->context_id))) {
							if($model->ticket_id) {
								$url = $ctx_ticket->profileGetUrl($model->ticket_id);
								$url .= '#comment' . $ctx_parts['id'];
							}
						}
					}
				}
			}
		}
		
		// Invoke context class
		if(!$url && $this->context) {
			if(null != ($ctx = Extension_DevblocksContext::get($this->context))) { /* @var $ctx Extension_DevblocksContext */
				if($ctx instanceof IDevblocksContextProfile) {
					/* @var $ctx IDevblocksContextProfile */
					$url = $ctx->profileGetUrl($this->context_id);
				}
				
				if(!$url) {
					$meta = $ctx->getMeta($this->context_id);
					if(isset($meta['permalink']) && !empty($meta['permalink']))
						$url = $meta['permalink'];
				}
			}
		}
		
		if(!$url) {
			$url = $url_writer->write('c=profiles&obj=worker&who=me&what=notifications', true);
		}
		
		return $url;
	}
	
	function markRead() {
		DAO_Notification::update($this->id, array(
			DAO_Notification::IS_READ => 1,
		));
		
		DAO_Notification::clearCountCache($this->worker_id);
	}
};

class View_Notification extends C4_AbstractView implements IAbstractView_Subtotals, IAbstractView_QuickSearch {
	const DEFAULT_ID = 'notifications';

	function __construct() {
		$this->id = self::DEFAULT_ID;
		$this->name = 'Notifications';
		$this->renderLimit = 100;
		$this->renderSortBy = SearchFields_Notification::CREATED_DATE;
		$this->renderSortAsc = false;

		$this->view_columns = [
			SearchFields_Notification::CREATED_DATE,
			SearchFields_Notification::ID,
		];
		
		$this->addColumnsHidden([
			SearchFields_Notification::CONTEXT,
			SearchFields_Notification::CONTEXT_ID,
			SearchFields_Notification::ENTRY_JSON,
			SearchFields_Notification::VIRTUAL_WORKER_SEARCH,
		]);

		$this->doResetCriteria();
	}
	
	function getParams($parse_placeholders=true) {
		$params = parent::getParams($parse_placeholders);

		// (ACL) Notifications are only readable by their owner and admins. This is applied at query time
		// (not stored), so a worker's own filters or search query can't override it.
		if(($acl_param = CerberusContexts::getAdminAclParam())) {
			$actor = CerberusContexts::getGroupAclActor() ?? CerberusApplication::getActiveWorker();
			$actor = CerberusContexts::polymorphActorToDictionary($actor);

			$params['req_owner_acl'] = ($actor && CerberusContexts::CONTEXT_WORKER == $actor->_context)
				? new DevblocksSearchCriteria(SearchFields_Notification::WORKER_ID, DevblocksSearchCriteria::OPER_EQ, intval($actor->id))
				: $acl_param
				;
		}

		return $params;
	}

	/**
	 * @return array
	 * @throws Exception_DevblocksDatabaseQueryTimeout
	 */
	protected function _getData() {
		return DAO_Notification::search(
			$this->view_columns,
			$this->getParams(),
			$this->renderLimit,
			$this->renderPage,
			$this->renderSortBy,
			$this->renderSortAsc,
			$this->renderTotal
		);
	}
	
	function getData() {
		$objects = $this->_getDataBoundedTimed();
		
		$this->_lazyLoadCustomFieldsIntoObjects($objects, 'SearchFields_Notification');
		
		return $objects;
	}

	function getDataAsObjects($ids=null, &$total=null) {
		return $this->_getDataAsObjects('DAO_Notification', $ids, $total);
	}
	
	function getDataSample($size) {
		return $this->_doGetDataSample('DAO_Notification', $size);
	}
	
	function getSubtotalFields() {
		$all_fields = $this->getParamsAvailable(true);
		
		$fields = [];

		if(is_array($all_fields))
		foreach($all_fields as $field_key => $field_model) {
			$pass = false;
			
			switch($field_key) {
				// DAO
				case SearchFields_Notification::ACTIVITY_POINT:
				case SearchFields_Notification::IS_READ:
				case SearchFields_Notification::WORKER_ID:
					$pass = true;
					break;
					
				// Valid custom fields
				default:
					if(DevblocksPlatform::strStartsWith($field_key, 'cf_')) {
						$pass = $this->_canSubtotalCustomField($field_key);
					} else if (str_starts_with($field_key, '*_')) {
						$pass = $this->_canSubtotalVirtualField($field_key);
					}
					break;
			}
			
			if($pass)
				$fields[$field_key] = $field_model;
		}
		
		return $fields;
	}
	
	function getSubtotalCounts($column) {
		$counts = [];
		$fields = $this->getFields();
		$context = CerberusContexts::CONTEXT_NOTIFICATION;

		if(!array_key_exists($column, $fields))
			return [];
		
		switch($column) {
			case SearchFields_Notification::ACTIVITY_POINT:
				$label_map = [];
				$translate = DevblocksPlatform::getTranslationService();
				
				$activities = DevblocksPlatform::getActivityPointRegistry();
				if(is_array($activities))
				foreach($activities as $k => $data) {
					$string_id = $data['params']['label_key'] ?? null;
					if(!empty($string_id)) {
						$label_map[$k] = $translate->_($string_id);
					}
				}
				$counts = $this->_getSubtotalCountForStringColumn($context, $column, $label_map, 'in', 'options[]');
				break;
				
			case SearchFields_Notification::IS_READ:
				$counts = $this->_getSubtotalCountForBooleanColumn($context, $column);
				break;
				
			case SearchFields_Notification::WORKER_ID:
				$workers = DAO_Worker::getAll();
				$label_map = [];
				foreach($workers as $worker_id => $worker)
					$label_map[$worker_id] = $worker->getName();
				$counts = $this->_getSubtotalCountForNumberColumn($context, $column, $label_map, 'in', 'worker_id[]');
				break;
			
			default:
				// Custom fields
				if(DevblocksPlatform::strStartsWith($column, 'cf_')) {
					$counts = $this->_getSubtotalCountForCustomColumn($context, $column);
				} else if(DevblocksPlatform::strStartsWith($column, '*_')) {
					$counts = $this->_getSubtotalCountForVirtualField($context, $column);
				}
				break;
		}
		
		return $counts;
	}
	
	function getQuickSearchDefaultFilter(?DevblocksSearchCriteria $criteria=null) : string {
		return 'activity';
	}
	
	function getQuickSearchFields() {
		$search_fields = SearchFields_Notification::getFields();
		
		$activities = array_map(function($e) { 
			return $e['params']['label_key'];
		}, DevblocksPlatform::getActivityPointRegistry());
		
		$fields = array(
			'activity' =>
				array(
					'type' => DevblocksSearchCriteria::TYPE_TEXT,
					'options' => array('param_key' => SearchFields_Notification::ACTIVITY_POINT),
					'examples' => [
						['type' => 'list', 'values' => $activities],
					],
				),
			'created' => 
				array(
					'type' => DevblocksSearchCriteria::TYPE_DATE,
					'options' => array('param_key' => SearchFields_Notification::CREATED_DATE),
				),
			'id' => 
				array(
					'type' => DevblocksSearchCriteria::TYPE_NUMBER,
					'options' => array('param_key' => SearchFields_Notification::ID),
					'examples' => [
						['type' => 'chooser', 'context' => CerberusContexts::CONTEXT_NOTIFICATION, 'q' => ''],
					]
				),
			'isRead' => 
				array(
					'type' => DevblocksSearchCriteria::TYPE_BOOL,
					'options' => array('param_key' => SearchFields_Notification::IS_READ),
				),
			'worker' => 
				array(
					'type' => DevblocksSearchCriteria::TYPE_VIRTUAL,
					'options' => array('param_key' => SearchFields_Notification::VIRTUAL_WORKER_SEARCH),
					'examples' => [
						['type' => 'search', 'context' => CerberusContexts::CONTEXT_WORKER, 'q' => ''],
					]
				),
			'worker.id' => 
				array(
					'type' => DevblocksSearchCriteria::TYPE_NUMBER,
					'options' => array('param_key' => SearchFields_Notification::WORKER_ID),
					'examples' => [
						['type' => 'chooser', 'context' => CerberusContexts::CONTEXT_WORKER, 'q' => ''],
					]
				),
		);
		
		// Add searchable custom fields
		
		$fields = self::_appendFieldsFromQuickSearchContext(CerberusContexts::CONTEXT_NOTIFICATION, $fields, null);
		
		// Add is_sortable
		
		$fields = self::_setSortableQuickSearchFields($fields, $search_fields);
		
		// Sort by keys
		
		ksort($fields);
		
		return $fields;
	}
	
	function getParamFromQuickSearchFieldTokens($field, $tokens) {
		switch($field) {
			case 'worker':
				return DevblocksSearchCriteria::getVirtualQuickSearchParamFromTokens($field, $tokens, SearchFields_Notification::VIRTUAL_WORKER_SEARCH);
				break;
			
			default:
				$search_fields = $this->getQuickSearchFields();
				return DevblocksSearchCriteria::getParamFromQueryFieldTokens($field, $tokens, $search_fields);
				break;
		}
		
		return false;
	}
	
	function render() {
		$this->_sanitize();
		
		$tpl = DevblocksPlatform::services()->template();
		$tpl->assign('id', $this->id);
		$tpl->assign('view', $this);

		$workers = DAO_Worker::getAll();
		$tpl->assign('workers', $workers);
		
		$results = $this->getData();
		list($data, $total) = $results;
		
		$tpl->assign('results', $results);
		$tpl->assign('data', $data);
		$tpl->assign('total', $total);
		
		$tpl->assign('view_template', 'devblocks:cerberusweb.core::internal/notifications/view.tpl');
		$tpl->display('devblocks:cerberusweb.core::internal/views/subtotals_and_view.tpl');
	}

	function renderVirtualCriteria($param) : void {
		$field = $param->field;
		
		switch($field) {
			case SearchFields_Notification::VIRTUAL_WORKER_SEARCH:
				echo sprintf("%s matches <b>%s</b>",
					DevblocksPlatform::strEscapeHtml(DevblocksPlatform::translateCapitalized('common.worker')),
					DevblocksPlatform::strEscapeHtml($param->value)
				);
				break;
				
			default:
				$this->_renderVirtualCriteria($param);
				break;
		}
	}

	function renderCriteriaParam($param) {
		$field = $param->field;
		$values = !is_array($param->value) ? array($param->value) : $param->value;

		switch($field) {
			case SearchFields_Notification::IS_READ:
				$this->_renderCriteriaParamBoolean($param);
				break;
				
			case SearchFields_Notification::WORKER_ID:
				$this->_renderCriteriaParamWorker($param);
				break;
				
			case SearchFields_Notification::ACTIVITY_POINT:
				$label_map = SearchFields_Notification::getLabelsForKeyValues($field, $values);
				parent::_renderCriteriaParamString($param, $label_map);
				break;
				
			default:
				parent::renderCriteriaParam($param);
				break;
		}
	}

	function getFields() {
		return SearchFields_Notification::getFields();
	}

	function doSetCriteria($field, $oper, $value) {
		$criteria = null;

		switch($field) {
			case SearchFields_Notification::WORKER_ID:
				$worker_ids = DevblocksPlatform::importGPC($_POST['worker_id'] ?? null, 'array',[]);
				$criteria = new DevblocksSearchCriteria($field,$oper,$worker_ids);
				break;
				
			case SearchFields_Notification::CREATED_DATE:
				$criteria = $this->_doSetCriteriaDate($field, $oper);
				break;
				
			case SearchFields_Notification::IS_READ:
				$bool = DevblocksPlatform::importGPC($_POST['bool'] ?? null, 'integer',1);
				$criteria = new DevblocksSearchCriteria($field,$oper,$bool);
				break;
				
			case SearchFields_Notification::ACTIVITY_POINT:
				$options = DevblocksPlatform::importGPC($_POST['options'] ?? null, 'array',[]);
				$criteria = new DevblocksSearchCriteria($field,DevblocksSearchCriteria::OPER_IN,$options);
				break;
				
			default:
				if(($virtual_criteria = $this->_doSetCriteriaVirtual($field, $_POST, $oper)))
					$criteria = $virtual_criteria;
				break;
		}

		if(!empty($criteria)) {
			$this->addParam($criteria);
			$this->renderPage = 0;
		}
	}
};

class Context_Notification extends Extension_DevblocksContext {
	const ID = CerberusContexts::CONTEXT_NOTIFICATION;
	const URI = 'notification';
	
	static function isReadableByActor($models, $actor) {
		// Only admins and the notification owner can read
		return self::isWriteableByActor($models, $actor);
	}
	
	static function isWriteableByActor($models, $actor) {
		// Only admins and the notification owner can modify
		
		if(!($actor = CerberusContexts::polymorphActorToDictionary($actor)))
			return CerberusContexts::denyEverything($models);
		
		if(CerberusContexts::isActorAnAdmin($actor))
			return CerberusContexts::allowEverything($models);
		
		if(!($dicts = CerberusContexts::polymorphModelsToDictionaries($models, CerberusContexts::CONTEXT_NOTIFICATION)))
			return CerberusContexts::denyEverything($models);
		
		$results = array_fill_keys(array_keys($dicts), false);
			
		switch($actor->_context) {
			// A notification owner can edit it
			case CerberusContexts::CONTEXT_WORKER:
				foreach($dicts as $context_id => $dict) {
					if($dict->assignee_id == $actor->id) {
						$results[$context_id] = true;
					}
				}
				break;
		}
		
		if(is_array($models)) {
			return $results;
		} else {
			return array_shift($results);
		}
	}
	
	static function isDeletableByActor($models, $actor) {
		return self::isWriteableByActor($models, $actor);
	}
	
	function getRandom() {
		return DAO_Notification::random();
	}
	
	function getMeta($context_id) {
		$url_writer = DevblocksPlatform::services()->url();
		
		if(null == ($notification = DAO_Notification::get($context_id)))
			return [];
		
		if(!($url = $notification->getURL())) {
			$url = $url_writer->writeNoProxy('c=internal&action=redirectRead&id='.$context_id, true);
		}
		
		return array(
			'id' => $notification->id,
			'name' => CerberusContexts::formatActivityLogEntry($notification->getEntry(), 'html'),
			'permalink' => $url,
			'updated' => $notification->created_date,
		);
	}
	
	function getPropertyLabels(DevblocksDictionaryDelegate $dict) {
		$labels = $dict->_labels;
		$prefix = $labels['_label'];
		
		if(!empty($prefix)) {
			array_walk($labels, function(&$label, $key) use ($prefix) {
				$label = preg_replace(sprintf("#^%s #", preg_quote($prefix)), '', $label);
				
				switch($key) {
				}
				
				$label = mb_convert_case($label, MB_CASE_LOWER);
				$label[0] = mb_convert_case($label[0], MB_CASE_UPPER);
			});
		}
		
		asort($labels);
		
		return $labels;
	}
	
	function getDefaultProperties() : array {
		return [
			'assignee__label',
			'target__label',
			'activity_point',
			'created',
			'is_read',
		];
	}
	
	function getContext($notification, &$token_labels, &$token_values, $prefix=null) {
		if(is_null($prefix))
			$prefix = 'Notification:';
		
		$translate = DevblocksPlatform::getTranslationService();
		$fields = DAO_CustomField::getByContext(CerberusContexts::CONTEXT_NOTIFICATION);
		$url_writer = DevblocksPlatform::services()->url();

		// Polymorph
		if(is_numeric($notification)) {
			$notification = DAO_Notification::get($notification);
		} elseif($notification instanceof Model_Notification) {
			// It's what we want already.
			DevblocksPlatform::noop();
		} elseif(is_array($notification)) {
			$notification = Cerb_ORMHelper::recastArrayToModel($notification, 'Model_Notification');
		} else {
			$notification = null;
		}
		
		// Token labels
		$token_labels = array(
			'_label' => $prefix,
			'id' => $prefix.$translate->_('common.id'),
			'created' => $prefix.$translate->_('common.created'),
			'event_json' => $prefix.'event JSON',
			'is_read' => $prefix.'is read',
			'target__label' => $prefix.$translate->_('common.target'),
			'activity_point' => $prefix.$translate->_('dao.context_activity_log.activity_point'),
			'message' => $prefix.$translate->_('common.message'),
			'message_html' => $prefix.'Message (HTML)',
			'url' => $prefix.$translate->_('common.url'),
		);
		
		// Token types
		$token_types = array(
			'_label' => 'context_url',
			'id' => Model_CustomField::TYPE_NUMBER,
			'created' => Model_CustomField::TYPE_DATE,
			'event_json' => Model_CustomField::TYPE_SINGLE_LINE,
			'is_read' => Model_CustomField::TYPE_CHECKBOX,
			'target__label' => 'context_url',
			'activity_point' => Model_CustomField::TYPE_SINGLE_LINE,
			'message' => Model_CustomField::TYPE_SINGLE_LINE,
			'message_html' => Model_CustomField::TYPE_SINGLE_LINE,
			'url' => Model_CustomField::TYPE_URL,
		);
		
		// Custom field/fieldset token labels
		if(false !== ($custom_field_labels = $this->_getTokenLabelsFromCustomFields($fields, $prefix)) && is_array($custom_field_labels))
			$token_labels = array_merge($token_labels, $custom_field_labels);
		
		// Custom field/fieldset token types
		if(false !== ($custom_field_types = $this->_getTokenTypesFromCustomFields($fields, $prefix)) && is_array($custom_field_types))
			$token_types = array_merge($token_types, $custom_field_types);
		
		// Token values
		$token_values = [];
		
		$token_values['_context'] = Context_Notification::ID;
		$token_values['_type'] = Context_Notification::URI;
		
		$token_values['_types'] = $token_types;
		
		if($notification) {
			$entry_model = $notification->getEntry();
			
			$message = CerberusContexts::formatActivityLogEntry($entry_model,'text');
			$message_html = CerberusContexts::formatActivityLogEntry($entry_model,'html');
			
			$token_values['_loaded'] = true;
			$token_values['_label'] = trim(strtr($message,"\r\n",' '));
			$token_values['activity_point'] = $notification->activity_point;
			$token_values['created'] = $notification->created_date;
			$token_values['event_json'] = json_encode($notification->entry);
			$token_values['id'] = $notification->id;
			$token_values['is_read'] = $notification->is_read;
			$token_values['message'] = $message;
			$token_values['message_html'] = $message_html;
			$token_values['url'] = $notification->getURL();
			
			$token_values['target__context'] = $notification->context;
			$token_values['target_id'] = $notification->context_id;
			
			// Custom fields
			$token_values = $this->_importModelCustomFieldsAsValues($entry_model, $token_values);
			
			// Url
			$redirect_url = $url_writer->writeNoProxy(sprintf("c=internal&a=redirectRead&id=%d", $notification->id), true);
			$token_values['url_markread'] = $redirect_url;
			
			// Assignee
			@$assignee_id = $notification->worker_id;
			$token_values['assignee_id'] = $assignee_id;
		}

		// Assignee
		$merge_token_labels = [];
		$merge_token_values = [];
		CerberusContexts::getContext(CerberusContexts::CONTEXT_WORKER, null, $merge_token_labels, $merge_token_values, '', true);

		CerberusContexts::merge(
			'assignee_',
			$prefix.'Assignee:',
			$merge_token_labels,
			$merge_token_values,
			$token_labels,
			$token_values
		);
		
		return true;
	}
	
	function getKeyToDaoFieldMap() {
		return [
			'activity_point' => DAO_Notification::ACTIVITY_POINT,
			'assignee_id' => DAO_Notification::WORKER_ID,
			'created' => DAO_Notification::CREATED_DATE,
			'id' => DAO_Notification::ID,
			'is_read' => DAO_Notification::IS_READ,
			'links' => '_links',
			'target__context' => DAO_Notification::CONTEXT,
			'target_id' => DAO_Notification::CONTEXT_ID,
			'worker_id' => DAO_Notification::WORKER_ID,
		];
	}
	
	function getKeyMeta($with_dao_fields=true) {
		$keys = parent::getKeyMeta($with_dao_fields);
		
		$keys['params'] = [
			'key' => 'params',
			'is_immutable' => false,
			'is_required' => true,
			'notes' => 'A key/value object of notification properties',
			'type' => 'object',
			'_reference' => [
				'params' => [
					'message' => 'The notification message with your own `{{variables}}`',
					'variables' => 'A key/value object of placeholder values',
					'urls' => 'A key/value object of optional variable urls in the format `ctx://record_type:123`',
				]
			],	
		];
		
		$keys['activity_point']['notes'] = "The event that triggered the notification (or `custom.other`)";
		$keys['is_read']['notes'] = "Has this been read by the worker?";
		$keys['target__context']['notes'] = "The [record type](/docs/records/types/) of the target record";
		$keys['target_id']['notes'] = "The ID of the target record";
		$keys['worker_id']['notes'] = "The ID of the [worker](/docs/records/types/worker/) who received the notification";
		
		unset($keys['assignee_id']);
		
		return $keys;
	}
	
	function getKeyAutocompleteSuggestions() : array {
		$activity_points = DevblocksPlatform::getActivityPointRegistry();
		
		return [
			'activity_point' => array_column($activity_points, 'point'),
			'target__context' => self::getAutocompleteRecordTypes(),
		];
	}
	
	function getDaoFieldsFromKeyAndValue($key, $value, &$out_fields, $data, &$error) {
		$dict_key = DevblocksPlatform::strLower($key);
		switch($dict_key) {
				
			case 'params':
				if(!is_array($value)) {
					$error = 'must be an object.';
					return false;
				}
				
				if(!($json = json_encode($value))) {
					$error = 'could not be JSON encoded.';
					return false;
				}
				
				$out_fields[DAO_Notification::ENTRY_JSON] = $json;
				break;
		}
		
		return true;
	}
	
	function lazyLoadGetKeys() {
		$lazy_keys = parent::lazyLoadGetKeys();
		return $lazy_keys;
	}

	function lazyLoadContextValues($token, $dictionary) {
		if(!isset($dictionary['id']))
			return;
		
		$context = CerberusContexts::CONTEXT_NOTIFICATION;
		$context_id = $dictionary['id'];
		
		$is_loaded = $dictionary['_loaded'] ?? false;
		$values = [];
		
		if(!$is_loaded) {
			$labels = [];
			CerberusContexts::getContext($context, $context_id, $labels, $values, null, true, true);
		}
		
		switch($token) {
			default:
				$defaults = $this->_lazyLoadDefaults($token, $dictionary);
				$values = array_merge($values, $defaults);
				break;
		}
		
		return $values;
	}
	
	function getChooserView($view_id=null) {
		$active_worker = CerberusApplication::getActiveWorker();

		if(empty($view_id))
			$view_id = 'chooser_'.str_replace('.','_',$this->id).time().mt_rand(0,9999);
	
		// View
		$defaults = C4_AbstractViewModel::loadFromClass($this->getViewClass());
		$defaults->id = $view_id;
		$defaults->is_ephemeral = true;

		$view = C4_AbstractViewLoader::getView($view_id, $defaults);
		$view->name = 'Notifications';
		
		$params = array(
			SearchFields_Notification::IS_READ => new DevblocksSearchCriteria(SearchFields_Notification::IS_READ, '=', 0),
		);
				
		if(!empty($active_worker)) {
			$params[SearchFields_Notification::WORKER_ID] = new DevblocksSearchCriteria(SearchFields_Notification::WORKER_ID,'in',array($active_worker->id));
		}
		
		$view->addParams($params, true);
		$view->addParamsDefault($params, true);
		$view->addParamsRequired([], true);
		
		$view->renderSortBy = SearchFields_Notification::CREATED_DATE;
		$view->renderSortAsc = false;
		$view->renderLimit = 10;
		$view->renderTemplate = 'contextlinks_chooser';
		return $view;
	}
	
	function getView($context=null, $context_id=null, $options=[], $view_id=null) {
		$view_id = !empty($view_id) ? $view_id : str_replace('.','_',$this->id);
		
		$defaults = C4_AbstractViewModel::loadFromClass($this->getViewClass());
		$defaults->id = $view_id;

		$view = C4_AbstractViewLoader::getView($view_id, $defaults);
		$view->name = 'Notifications';
		
		$params_req = [];
		$view->addParamsRequired($params_req, true);
		
		$view->renderTemplate = 'context';
		return $view;
	}
};