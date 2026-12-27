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

class DAO_MailQueue extends Cerb_ORMHelper {
	const HINT_TO = 'hint_to';
	const ID = 'id';
	const IS_QUEUED = 'is_queued';
	const PARAMS_JSON = 'params_json';
	const QUEUE_DELIVERY_DATE = 'queue_delivery_date';
	const QUEUE_FAILS = 'queue_fails';
	const NAME = 'name';
	const TICKET_ID = 'ticket_id';
	const TOKEN = 'token';
	const TYPE = 'type';
	const UPDATED = 'updated';
	const WORKER_ID = 'worker_id';
	
	private function __construct() {}

	static function getFields() {
		$validation = DevblocksPlatform::services()->validation();
		
		// text
		$validation
			->addField(self::HINT_TO)
			->string()
			->setMaxLength(65535)
			;
		// int(10) unsigned
		$validation
			->addField(self::ID)
			->id()
			->setEditable(false)
			;
		// tinyint(3) unsigned
		$validation
			->addField(self::IS_QUEUED)
			->bit()
			;
		// longtext
		$validation
			->addField(self::PARAMS_JSON)
			->string()
			->setMaxLength('32 bits')
			;
		// int(10) unsigned
		$validation
			->addField(self::QUEUE_DELIVERY_DATE)
			->uint(4)
			;
		// tinyint(3) unsigned
		$validation
			->addField(self::QUEUE_FAILS)
			->uint(1)
			;
		// varchar(255)
		$validation
			->addField(self::NAME, DevblocksPlatform::translateCapitalized('message.header.subject'))
			->string($validation::STRING_UTF8MB4)
			->setMaxLength(255)
			;
		// int(10) unsigned
		$validation
			->addField(self::TICKET_ID)
			->id()
			->addValidator($validation->validators()->contextId(CerberusContexts::CONTEXT_TICKET, true))
			;
		// varchar(16)
		$validation
			->addField(self::TOKEN)
			->string()
			->setMaxLength(16)
			;
		// varchar(255)
		$validation
			->addField(self::TYPE)
			->string()
			->setMaxLength(255)
			->setRequired(true)
			->setPossibleValues(['mail.compose', 'mail.transactional', 'ticket.reply', 'ticket.forward'])
			;
		// int(10) unsigned
		$validation
			->addField(self::UPDATED)
			->timestamp()
			;
		// int(10) unsigned
		$validation
			->addField(self::WORKER_ID)
			->id()
			->addValidator($validation->validators()->contextId(CerberusContexts::CONTEXT_WORKER, true))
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
		
		if(!array_key_exists(self::TOKEN, $fields)) {
			do {
				$token = substr(DevblocksPlatform::services()->string()->base64UrlEncode(random_bytes(48)), 0, 10);
			} while(false != DAO_Message::getByToken($token));
			$fields[self::TOKEN] = $token;
		}
		
		$sql = "INSERT INTO mail_queue () VALUES ()";
		$db->ExecuteMaster($sql);
		$id = $db->LastInsertId();
		
		CerberusContexts::checkpointCreations(CerberusContexts::CONTEXT_DRAFT, $id);
		
		self::update($id, $fields);
		
		return $id;
	}
	
	static function update($ids, $fields, $check_deltas=true) {
		$context = CerberusContexts::CONTEXT_DRAFT;
		
		if(!array_key_exists(self::UPDATED, $fields))
			$fields[self::UPDATED] = time();
		
		// Send events
		if($check_deltas) {
			CerberusContexts::checkpointChanges(CerberusContexts::CONTEXT_DRAFT, $ids);
		}
		
		self::_updateAbstract($context, $ids, $fields);
		
		parent::_update($ids, 'mail_queue', $fields);
		
		// Send events
		if($check_deltas) {
			// Log the context update
			DevblocksPlatform::markContextChanged(CerberusContexts::CONTEXT_DRAFT, $ids);
		}
	}
	
	static function updateWhere($fields, $where) {
		parent::_updateWhere('mail_queue', $fields, $where);
	}
	
	static public function onBeforeUpdateByActor($actor, &$fields, $id=null, &$error=null) {
		$context = CerberusContexts::CONTEXT_DRAFT;
		
		if(!self::_onBeforeUpdateByActorCheckContextPrivs($actor, $context, $id, $error))
			return false;
		
		// The draft's type, whether it's changing or not
		$draft = $id ? DAO_MailQueue::get($id) : null;
		$draft_type = $fields[self::TYPE] ?? ($draft->type ?? null);
		
		// (Security) Check the draft's sender on every change, even when the type isn't changing
		if(in_array($draft_type, ['mail.compose','ticket.reply','ticket.forward'])) {
			if(array_key_exists(self::WORKER_ID, $fields)) {
				$worker_id = $fields[self::WORKER_ID] ?? null;
				
				if(!$worker_id) {
					$error = "Invalid 'worker_id' value.";
					return false;
				}
				
				if(!CerberusContexts::isOwnableBy(CerberusContexts::CONTEXT_WORKER, $worker_id, $actor)) {
					$error = "You do not have permission to create drafts for this worker.";
					return false;
				}
			}
		}

		// Workers can only compose from groups they're members of
		if(
			Model_MailQueue::TYPE_COMPOSE == $draft_type
			&& ($actor_dict = CerberusContexts::polymorphActorToDictionary($actor))
			&& CerberusContexts::CONTEXT_WORKER == $actor_dict->_context
			&& !CerberusContexts::isActorAnAdmin($actor_dict)
			&& ($actor_worker = DAO_Worker::get($actor_dict->id))
		) {
			if(array_key_exists(self::PARAMS_JSON, $fields)) {
				$compose_params = json_decode($fields[self::PARAMS_JSON] ?? '', true);
			} else {
				$compose_params = $draft->params ?? [];
			}

			$compose_group_id = intval(is_array($compose_params) ? ($compose_params['group_id'] ?? 0) : 0);
			$compose_bucket_id = intval(is_array($compose_params) ? ($compose_params['bucket_id'] ?? 0) : 0);

			if(
				!$compose_group_id
				|| !$actor_worker->isGroupMember($compose_group_id)
				|| ($compose_bucket_id && (!($compose_bucket = DAO_Bucket::get($compose_bucket_id)) || $compose_bucket->group_id != $compose_group_id))
			) {
				$error = "You can only compose from groups you are a member of.";
				return false;
			}
		}

		// Transactional drafts set their own sender, so only admins can create them or change their params as a
		// worker (automations aren't workers). Re-saving the same params, like rescheduling, is allowed.
		if(
			($actor_dict = CerberusContexts::polymorphActorToDictionary($actor))
			&& CerberusContexts::CONTEXT_WORKER == $actor_dict->_context
			&& !CerberusContexts::isActorAnAdmin($actor_dict)
		) {
			$is_now_transactional = Model_MailQueue::TYPE_TRANSACTIONAL == ($fields[self::TYPE] ?? null)
				&& (!$draft || Model_MailQueue::TYPE_TRANSACTIONAL != $draft->type);

			$is_changing_transactional_params = $draft
				&& Model_MailQueue::TYPE_TRANSACTIONAL == $draft->type
				&& array_key_exists(self::PARAMS_JSON, $fields)
				&& json_decode($fields[self::PARAMS_JSON] ?? '', true) != $draft->params;

			if($is_now_transactional || $is_changing_transactional_params) {
				$error = "Only administrators can create or modify transactional drafts.";
				return false;
			}
		}

		if(in_array($draft_type, [Model_MailQueue::TYPE_TICKET_REPLY, Model_MailQueue::TYPE_TICKET_FORWARD])) {
			$ticket_id = intval($fields[self::TICKET_ID] ?? ($draft->ticket_id ?? 0));

			if(array_key_exists(self::PARAMS_JSON, $fields)) {
				$draft_params = json_decode($fields[self::PARAMS_JSON] ?? '', true);
			} else {
				$draft_params = $draft->params ?? [];
			}

			if(!$ticket_id || !($ticket = DAO_Ticket::get($ticket_id)) || !Context_Ticket::isWriteableByActor($ticket, $actor)) {
				$error = "You do not have permission to reply to this ticket.";
				return false;
			}

			if(
				($in_reply_message_id = intval(is_array($draft_params) ? ($draft_params['in_reply_message_id'] ?? 0) : 0))
				&& (!($in_reply_message = DAO_Message::get($in_reply_message_id)) || $in_reply_message->ticket_id != $ticket_id)
			) {
				$error = "The message being replied to is not on this ticket.";
				return false;
			}
		}

		// (Security) Queueing a draft to send needs the same role privileges as sending it from the web
		if(
			!empty($fields[self::IS_QUEUED])
			&& ($actor_dict = CerberusContexts::polymorphActorToDictionary($actor))
			&& CerberusContexts::CONTEXT_WORKER == $actor_dict->_context
			&& ($actor_worker = DAO_Worker::get($actor_dict->id))
			&& !self::_isQueueAllowedByWorkerPrivs($actor_worker, $draft_type, array_key_exists(self::PARAMS_JSON, $fields) ? json_decode($fields[self::PARAMS_JSON] ?? '', true) : ($draft->params ?? []), $error)
		) {
			return false;
		}
		
		// Attached files must already be downloadable by the actor (or already be on this draft)
		if(array_key_exists(self::PARAMS_JSON, $fields)) {
			$params = json_decode($fields[self::PARAMS_JSON] ?? '', true);
			$file_ids = array_filter(DevblocksPlatform::sanitizeArray(is_array($params['file_ids'] ?? null) ? $params['file_ids'] : [], 'int'));

			if($file_ids) {
				$existing_ids = $id ? array_keys(DAO_Attachment::getByContextIds($context, $id)) : [];

				if(($new_ids = array_diff($file_ids, $existing_ids)) && array_diff($new_ids, Context_Attachment::filterDownloadableByActor($new_ids, $actor))) {
					$error = "You do not have permission to attach one or more of these files.";
					return false;
				}
			}
			
			// File custom fields set on send must also be downloadable by the actor
			if(is_array($params) && $params !== self::filterCustomFieldFilesByActor($params, $actor)) {
				$error = "You do not have permission to attach one or more of these files.";
				return false;
			}
		}

		return true;
	}
	
	/**
	 * Whether a worker's role allows sending a draft of this type with these params
	 */
	private static function _isQueueAllowedByWorkerPrivs(Model_Worker $worker, ?string $draft_type, $params, &$error=null) : bool {
		if(!is_array($params))
			$params = [];
		
		$privs = [];
		
		switch($draft_type) {
			case Model_MailQueue::TYPE_COMPOSE:
				$privs[] = sprintf('contexts.%s.create', CerberusContexts::CONTEXT_TICKET);
				break;
			
			case Model_MailQueue::TYPE_TICKET_REPLY:
				$privs[] = 'core.display.actions.reply';
				break;
			
			case Model_MailQueue::TYPE_TICKET_FORWARD:
				$privs[] = 'core.display.actions.forward';
				break;
			
			default:
				return true;
		}
		
		if(Model_Ticket::STATUS_CLOSED == intval($params['status_id'] ?? -1))
			$privs[] = 'core.ticket.actions.close';
		
		if(Model_Ticket::STATUS_DELETED == intval($params['status_id'] ?? -1))
			$privs[] = sprintf('contexts.%s.delete', CerberusContexts::CONTEXT_TICKET);
		
		if(!empty($params['options_dont_send']))
			$privs[] = 'core.mail.save_without_sending';
		
		foreach($privs as $priv) {
			if(!$worker->hasPriv($priv)) {
				$error = DevblocksPlatform::translate('error.core.no_acl.edit');
				return false;
			}
		}
		
		return true;
	}
	
	/**
	 * Only keep files in File/Files custom field values (`custom_fields`, `message_custom_fields`)
	 * that the actor can already download, since the record they're set on grants access to them.
	 */
	static function filterCustomFieldFilesByActor(array $params, $actor) : array {
		$custom_fields = DAO_CustomField::getAll();
		
		foreach(['custom_fields', 'message_custom_fields'] as $params_key) {
			if(!is_array($params[$params_key] ?? null))
				continue;
			
			foreach($params[$params_key] as $field_id => $value) {
				if(!($custom_field = $custom_fields[$field_id] ?? null))
					continue;
				
				if(!in_array($custom_field->type, [Model_CustomField::TYPE_FILE, Model_CustomField::TYPE_FILES]))
					continue;
				
				$is_multiple = Model_CustomField::TYPE_FILES == $custom_field->type;
				$values = is_array($value) ? $value : [$value];
				$file_ids = [];
				
				// Parse IDs the same way as DAO_CustomFieldValue::formatAndSetFieldValues()
				foreach($values as $k => $v) {
					if(is_null($v)) {
						$file_ids[$k] = 0;
					} else if(!is_scalar($v)) {
						$file_ids[$k] = -1;
					// Removing a file doesn't grant access to it
					} else if($is_multiple && '-' == substr($v, 0, 1)) {
						$file_ids[$k] = 0;
					} else {
						$file_ids[$k] = intval($is_multiple ? ltrim($v, '+-') : $v);
					}
				}
				
				$allowed_ids = array_filter($file_ids) ? Context_Attachment::filterDownloadableByActor($file_ids, $actor) : [];
				
				// Keep blanks, removals, and downloadable files
				$allowed_values = array_filter($values, fn($k) => !$file_ids[$k] || in_array($file_ids[$k], $allowed_ids), ARRAY_FILTER_USE_KEY);
				
				if($is_multiple) {
					if(count($allowed_values) != count($values))
						$params[$params_key][$field_id] = array_values($allowed_values);
					
				// A single file can't be an array
				} else if($values && (is_array($value) || !$allowed_values)) {
					$params[$params_key][$field_id] = current($allowed_values) ?: '';
				}
			}
		}
		
		return $params;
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
		$deleted = false;

		if(is_array($do))
		foreach($do as $k => $v) {
			switch($k) {
				case 'status':
					switch($v) {
						case 'queue':
							$change_fields[DAO_MailQueue::IS_QUEUED] = 1;
							$change_fields[DAO_MailQueue::QUEUE_FAILS] = 0;
							break;
							
						case 'draft':
							$change_fields[DAO_MailQueue::IS_QUEUED] = 0;
							$change_fields[DAO_MailQueue::QUEUE_FAILS] = 0;
							break;
							
						case 'delete':
							$deleted = true;
							break;
					}
					break;
				default:
					break;
			}
		}
		
		if(!$deleted) {
			CerberusContexts::checkpointChanges(CerberusContexts::CONTEXT_DRAFT, $ids);
			
			if(!empty($change_fields))
				DAO_MailQueue::update($ids, $change_fields, false);
			
			DevblocksPlatform::markContextChanged(CerberusContexts::CONTEXT_DRAFT, $ids);
		} else {
			CerberusContexts::logActivityRecordDelete(CerberusContexts::CONTEXT_DRAFT, $ids);
			
			DAO_MailQueue::delete($ids);
		}
		
		return true;
	}
	
	/**
	 * @param string $where
	 * @param mixed $sortBy
	 * @param mixed $sortAsc
	 * @param integer $limit
	 * @return Model_MailQueue[]
	 */
	static function getWhere($where=null, $sortBy=null, $sortAsc=true, $limit=null) {
		$db = DevblocksPlatform::services()->database();

		list($where_sql, $sort_sql, $limit_sql) = self::_getWhereSQL($where, $sortBy, $sortAsc, $limit);
		
		// SQL
		$sql = "SELECT id, worker_id, updated, type, token, ticket_id, hint_to, name, params_json, is_queued, queue_delivery_date, queue_fails ".
			"FROM mail_queue ".
			$where_sql.
			$sort_sql.
			$limit_sql
		;
		$rs = $db->QueryReader($sql);
		
		return self::_getObjectsFromResult($rs);
	}

	/**
	 * @param integer $id
	 * @return Model_MailQueue	 */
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
	
	public static function getByToken($token) {
		if(empty($token))
			return null;
		
		$objects = self::getWhere(sprintf("%s = %s",
			self::TOKEN,
			self::qstr($token)
		));
		
		return array_shift($objects);
	}
	
	static function getDraftsByTicketIds($ids, $max_age=600, $ignore_worker_ids=[]) {
		$ids = DevblocksPlatform::sanitizeArray($ids, 'int', array('unique','nonzero'));
		$ignore_worker_ids = DevblocksPlatform::sanitizeArray($ignore_worker_ids, 'int', array('unique','nonzero'));
		
		if(empty($ids))
			return [];

		$results = self::getWhere(sprintf("%s != %d AND %s = %d AND %s in (%s) AND %s >= %d %s",
			DAO_MailQueue::TICKET_ID,
			0, // ticket_id exists
			DAO_MailQueue::IS_QUEUED,
			0, // is a draft
			DAO_MailQueue::TICKET_ID,
			implode(',', $ids), // is for one of these tickets
			DAO_MailQueue::UPDATED,
			time() - $max_age, // is no older than $max_age in secs
			(!empty($ignore_worker_ids) // doesn't include one of these workers (optional) 
				? sprintf("AND %s NOT IN (%s) ", DAO_MailQueue::WORKER_ID, implode(',', $ignore_worker_ids)) 
				: ''
			)
		));
		
		$out = [];
		
		if(is_array($results))
		foreach($results as $draft) {
			// Only use the newest draft per ticket
			if(
				array_key_exists($draft->ticket_id, $out)
				&& $out[$draft->ticket_id]->updated > $draft->updated
			)
				continue;
			
			unset($draft->params);
			
			$out[$draft->ticket_id] = $draft;
		}
		
		return $out;
	}
	
	/**
	 * @param mysqli_result|false $rs
	 * @return Model_MailQueue[]
	 */
	static private function _getObjectsFromResult($rs) {
		$objects = [];
		
		if(!($rs instanceof mysqli_result))
			return false;
		
		while($row = mysqli_fetch_assoc($rs)) {
			$object = new Model_MailQueue();
			$object->id = $row['id'];
			$object->worker_id = $row['worker_id'];
			$object->updated = $row['updated'];
			$object->token = $row['token'];
			$object->type = $row['type'];
			$object->ticket_id = $row['ticket_id'];
			$object->hint_to = $row['hint_to'];
			$object->name = $row['name'];
			$object->is_queued = $row['is_queued'];
			$object->queue_delivery_date = $row['queue_delivery_date'];
			$object->queue_fails = $row['queue_fails'];
			
			// Unserialize params
			$params_json = $row['params_json'];
			if(!empty($params_json))
				$object->params = json_decode($params_json, true);
			
			$objects[$object->id] = $object;
		}
		
		mysqli_free_result($rs);
		
		return $objects;
	}
	
	static function random() {
		return self::_getRandom('mail_queue');
	}
	
	static function delete($ids) {
		$db = DevblocksPlatform::services()->database();
		
		if(!is_array($ids)) $ids = [$ids];
		$ids = DevblocksPlatform::sanitizeArray($ids, 'int');
		
		if(empty($ids)) return false;
		
		$context = CerberusContexts::CONTEXT_DRAFT;
		$ids_list = implode(',', self::qstrArray($ids));
		
		parent::_deleteAbstractBefore($context, $ids);
		
		$db->ExecuteMaster(sprintf("DELETE FROM mail_queue WHERE id IN (%s)", $ids_list));
		
		parent::_deleteAbstractAfter($context, $ids);
		
		return true;
	}
	
	public static function getSearchQueryComponents($columns, $params, $sortBy=null, $sortAsc=null) {
		$fields = SearchFields_MailQueue::getFields();
		
		list(,$wheres) = parent::_parseSearchParams($params, $columns, 'SearchFields_MailQueue', $sortBy);
		
		$select_sql = sprintf("SELECT ".
			"mail_queue.id as %s, ".
			"mail_queue.worker_id as %s, ".
			"mail_queue.updated as %s, ".
			"mail_queue.token as %s, ".
			"mail_queue.type as %s, ".
			"mail_queue.ticket_id as %s, ".
			"mail_queue.hint_to as %s, ".
			"mail_queue.name as %s, ".
			"mail_queue.is_queued as %s, ".
			"mail_queue.queue_delivery_date as %s, ".
			"mail_queue.queue_fails as %s ",
				SearchFields_MailQueue::ID,
				SearchFields_MailQueue::WORKER_ID,
				SearchFields_MailQueue::UPDATED,
				SearchFields_MailQueue::TOKEN,
				SearchFields_MailQueue::TYPE,
				SearchFields_MailQueue::TICKET_ID,
				SearchFields_MailQueue::HINT_TO,
				SearchFields_MailQueue::NAME,
				SearchFields_MailQueue::IS_QUEUED,
				SearchFields_MailQueue::QUEUE_DELIVERY_DATE,
				SearchFields_MailQueue::QUEUE_FAILS
			);
			
		$join_sql = "FROM mail_queue ";
		
		$where_sql = "".
			(!empty($wheres) ? sprintf("WHERE %s ",implode(' AND ',$wheres)) : "WHERE 1 ");
			
		$sort_sql = self::_buildSortClause($sortBy, $sortAsc, $fields, $select_sql, 'SearchFields_MailQueue');
		
		$result = array(
			'primary_table' => 'mail_queue',
			'select' => $select_sql,
			'join' => $join_sql,
			'where' => $where_sql,
			'sort' => $sort_sql,
		);
		
		return $result;
	}
	
	/**
	 *
	 * @param array $columns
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
		
		return self::_searchWithTimeout(
			SearchFields_MailQueue::ID,
			$select_sql,
			$join_sql,
			$where_sql,
			$sort_sql,
			$page,
			$limit,
			$withCounts
		);
	}
	
	static function maint() {
	}
	
	public static function getFieldsFromMessageProperties($properties, ?string $draft_type=null) {
		$change_fields = [];
		$params = [];
		
		if(array_key_exists('ticket_id', $properties)) {
			$params['ticket_id'] = $properties['ticket_id'];
			$change_fields[DAO_MailQueue::TICKET_ID] = $properties['ticket_id'];
		}
		
		if(array_key_exists('message_id', $properties))
			$params['in_reply_message_id'] = $properties['message_id'];
		
		if(array_key_exists('to', $properties)) {
			$params['to'] = $properties['to'];
			$change_fields[DAO_MailQueue::HINT_TO] = $properties['to'];
		} else {
			$change_fields[DAO_MailQueue::HINT_TO] = '(participants)';
		}
		
		if(array_key_exists('cc', $properties))
			$params['cc'] = $properties['cc'];
		
		if(array_key_exists('bcc', $properties))
			$params['bcc'] = $properties['bcc'];
		
		if($draft_type == Model_MailQueue::TYPE_TRANSACTIONAL) {
			if (array_key_exists('from', $properties))
				$params['from'] = $properties['from'];
			
			if (array_key_exists('from_personal', $properties))
				$params['from_personal'] = $properties['from_personal'];
			
			if (array_key_exists('reply_to', $properties))
				$params['reply_to'] = $properties['reply_to'];
			
			if (array_key_exists('return_path', $properties))
				$params['return_path'] = $properties['return_path'];
		}
		
		if(array_key_exists('subject', $properties)) {
			$params['subject'] = $properties['subject'];
			$change_fields[DAO_MailQueue::NAME] = $properties['subject'];
		}
		
		if(array_key_exists('is_autoreply', $properties))
			$params['is_autoreply'] = true;
		
		if(array_key_exists('content', $properties))
			$params['content'] = $properties['content'];
		
		if(array_key_exists('content_format', $properties))
			$params['format'] = $properties['content_format'];
		
		if(array_key_exists('html_template_id', $properties))
			$params['html_template_id'] = $properties['html_template_id'];
		
		if(array_key_exists('status_id', $properties))
			$params['status_id'] = $properties['status_id'];
		
		if(array_key_exists('group_id', $properties))
			$params['group_id'] = $properties['group_id'];
		
		if(array_key_exists('bucket_id', $properties))
			$params['bucket_id'] = $properties['bucket_id'];
		
		if(array_key_exists('owner_id', $properties))
			$params['owner_id'] = $properties['owner_id'];
		
		if(array_key_exists('worker_id', $properties)) {
			$params['worker_id'] = $properties['worker_id'];
			$change_fields[DAO_MailQueue::WORKER_ID] = $properties['worker_id'];
		}
		
		if(array_key_exists('ticket_reopen', $properties))
			$params['ticket_reopen'] = $properties['ticket_reopen'];
		
		if(array_key_exists('gpg_encrypt', $properties))
			$params['options_gpg_encrypt'] = $properties['gpg_encrypt'];
		
		if(array_key_exists('gpg_sign', $properties))
			$params['options_gpg_sign'] = $properties['gpg_sign'];
		
		if(array_key_exists('dont_send', $properties))
			$params['options_dont_send'] = $properties['dont_send'] ? 1 : 0;
		
		if(array_key_exists('is_forward', $properties))
			$params['is_forward'] = $properties['is_forward'];
		
		if(array_key_exists('forward_files', $properties))
			$params['file_ids'] = $properties['forward_files'];
		
		if(array_key_exists('send_at', $properties))
			$params['send_at'] = $properties['send_at'];
		
		if(array_key_exists('custom_fields', $properties))
			$params['custom_fields'] = $properties['custom_fields'];
		
		if(array_key_exists('message_custom_fields', $properties))
			$params['message_custom_fields'] = $properties['message_custom_fields'];
		
		$change_fields[DAO_MailQueue::PARAMS_JSON] = json_encode($params);
		$change_fields[DAO_MailQueue::UPDATED] = time();
		
		return $change_fields;
	}
};

class SearchFields_MailQueue extends DevblocksSearchFields {
	const ID = 'm_id';
	const WORKER_ID = 'm_worker_id';
	const UPDATED = 'm_updated';
	const TOKEN = 'm_token';
	const TYPE = 'm_type';
	const TICKET_ID = 'm_ticket_id';
	const HINT_TO = 'm_hint_to';
	const NAME = 'm_name';
	const IS_QUEUED = 'm_is_queued';
	const QUEUE_DELIVERY_DATE = 'm_queue_delivery_date';
	const QUEUE_FAILS = 'm_queue_fails';
	
	const VIRTUAL_WORKER_SEARCH = '*_worker_search';
	
	static private $_fields = null;
	
	static function getTableName() : string {
		return 'mail_queue';
	}
	
	static function getPrimaryKey() : string {
		return sprintf('%s.%s', self::getTableName(), DAO_MailQueue::ID);
	}
	
	static function getUpdatedKey() : string {
		return sprintf('%s.%s', self::getTableName(), DAO_MailQueue::UPDATED);
	}

	static function getCustomFieldContextKeys() {
		return array(
			CerberusContexts::CONTEXT_DRAFT => new DevblocksSearchFieldContextKeys('mail_queue.id', self::ID),
			CerberusContexts::CONTEXT_TICKET => new DevblocksSearchFieldContextKeys('mail_queue.ticket_id', self::TICKET_ID),
			CerberusContexts::CONTEXT_WORKER => new DevblocksSearchFieldContextKeys('mail_queue.worker_id', self::WORKER_ID),
		);
	}
	
	static function getWhereSQL(DevblocksSearchCriteria $param) {
		switch($param->field) {
			case self::VIRTUAL_WORKER_SEARCH:
				return self::_getWhereSQLFromVirtualSearchField($param, CerberusContexts::CONTEXT_WORKER, 'mail_queue.worker_id');
			
			default:
				if(DevblocksPlatform::strStartsWith($param->field, 'cf_')) {
					return self::_getWhereSQLFromCustomFields($param);
				} else {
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
			case SearchFields_MailQueue::ID:
				$models = DAO_MailQueue::getIds($values);
				$dicts = DevblocksDictionaryDelegate::getDictionariesFromModels($models, CerberusContexts::CONTEXT_DRAFT);
				return array_column(DevblocksPlatform::objectsToArrays($dicts), '_label', 'id');
				
			case SearchFields_MailQueue::TYPE:
				$label_map = array(
					'mail.compose' => 'Compose',
					'mail.transactional' => 'Transactional',
					'ticket.reply' => 'Reply',
					'ticket.forward' => 'Forward',
				);
				return $label_map;
				
			case SearchFields_MailQueue::WORKER_ID:
				$models = DAO_Worker::getIds($values);
				$dicts = DevblocksDictionaryDelegate::getDictionariesFromModels($models, CerberusContexts::CONTEXT_WORKER);
				return array_column(DevblocksPlatform::objectsToArrays($dicts), '_label', 'id');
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
			self::ID => new DevblocksSearchField(self::ID, 'mail_queue', 'id', $translate->_('common.id'), Model_CustomField::TYPE_NUMBER, true),
			self::WORKER_ID => new DevblocksSearchField(self::WORKER_ID, 'mail_queue', 'worker_id', ucwords($translate->_('common.worker')), Model_CustomField::TYPE_NUMBER, true),
			self::UPDATED => new DevblocksSearchField(self::UPDATED, 'mail_queue', 'updated', ucwords($translate->_('common.updated')), Model_CustomField::TYPE_DATE, true),
			self::TOKEN => new DevblocksSearchField(self::TOKEN, 'mail_queue', 'token', $translate->_('common.token'), Model_CustomField::TYPE_SINGLE_LINE, true),
			self::TYPE => new DevblocksSearchField(self::TYPE, 'mail_queue', 'type', $translate->_('mail_queue.type'), Model_CustomField::TYPE_SINGLE_LINE, true),
			self::TICKET_ID => new DevblocksSearchField(self::TICKET_ID, 'mail_queue', 'ticket_id', $translate->_('mail_queue.ticket_id'), Model_CustomField::TYPE_NUMBER, true),
			self::HINT_TO => new DevblocksSearchField(self::HINT_TO, 'mail_queue', 'hint_to', $translate->_('message.header.to'), Model_CustomField::TYPE_SINGLE_LINE, true),
			self::NAME => new DevblocksSearchField(self::NAME, 'mail_queue', 'name', $translate->_('common.name'), Model_CustomField::TYPE_SINGLE_LINE, true),
			self::IS_QUEUED => new DevblocksSearchField(self::IS_QUEUED, 'mail_queue', 'is_queued', $translate->_('mail_queue.is_queued'), Model_CustomField::TYPE_CHECKBOX, true),
			self::QUEUE_DELIVERY_DATE => new DevblocksSearchField(self::QUEUE_DELIVERY_DATE, 'mail_queue', 'queue_delivery_date', $translate->_('mail_queue.queue_delivery_date'), Model_CustomField::TYPE_DATE, true),
			self::QUEUE_FAILS => new DevblocksSearchField(self::QUEUE_FAILS, 'mail_queue', 'queue_fails', $translate->_('mail_queue.queue_fails'), Model_CustomField::TYPE_NUMBER, true),
				
			self::VIRTUAL_WORKER_SEARCH => new DevblocksSearchField(self::VIRTUAL_WORKER_SEARCH, '*', 'worker_search', null, null, true),
		];
		
		// Virtual fields
		if(($virtual_columns = DevblocksSearchField::getVirtualFields(links: false, has_fieldset:false, watchers: false)))
			$columns = array_merge($columns, $virtual_columns);
		
		// Sort by label (translation-conscious)
		DevblocksPlatform::sortObjects($columns, 'db_label');

		return $columns;
	}
};

class Model_MailQueue extends DevblocksRecordModel {
	const TYPE_COMPOSE = 'mail.compose';
	const TYPE_TRANSACTIONAL = 'mail.transactional';
	const TYPE_TICKET_FORWARD = 'ticket.forward';
	const TYPE_TICKET_REPLY = 'ticket.reply';
	
	public $id;
	public $worker_id;
	public $updated;
	public $token;
	public $type;
	public $ticket_id;
	public $hint_to;
	public $name;
	public $params = [];
	public $is_queued;
	public $queue_delivery_date;
	public $queue_fails;
	
	private $_ticket = null;
	private $_message = null;
	
	public function getTicket() {
		if(!$this->_ticket)
			$this->_ticket = DAO_Ticket::get($this->ticket_id);
		
		return $this->_ticket;
	}
	
	public function setTicket(Model_Ticket $ticket) {
		$this->_ticket = $ticket;
	}
	
	public function getMessage() {
		if(!$this->_message) {
			if(false != ($message_id = $this->getParam('in_reply_message_id', 0)))
				$this->_message = DAO_Message::get($message_id);
		}
		
		return $this->_message;
	}
	
	public function setMessage(Model_Message $message) {
		$this->_message = $message;
	}
	
	public function getWorker() {
		return DAO_Worker::get($this->worker_id);
	}
	
	public function getContent() {
		$message_properties = [
			'group_id' => $this->getParam('group_id', 0),
			'content' => $this->getParam('content', ''),
			'content_format' => $this->getParam('format', ''),
			'message_id' => $this->getParam('in_reply_message_id', 0),
		];
		
		if($this->hasParam('bucket_id'))
			$message_properties['bucket_id'] = $this->getParam('bucket_id');
		
		$commands = [];
		
		if(($worker = $this->getWorker())) {
			switch ($this->type) {
				case Model_MailQueue::TYPE_TICKET_REPLY:
				case Model_MailQueue::TYPE_TICKET_FORWARD:
					CerberusMail::parseReplyHashCommands($worker, $message_properties, $commands);
					break;
				
				case Model_MailQueue::TYPE_COMPOSE:
					CerberusMail::parseComposeHashCommands($worker, $message_properties, $commands);
					break;
			}
		}
		
		$preview_message = new Model_DevblocksOutboundEmail($this->type, $message_properties);
		
		if($preview_message->isBodyFormatted()) {
			$output = $preview_message->getBodyTemplateFromContent('saved', 'html');
			$output = DevblocksPlatform::parseMarkdown($output);
			
			// Outside images only from the allowlist, since replies and forwards quote senders' text
			$filter = new Cerb_HTMLPurifier_URIFilter_Email(false);
			return DevblocksPlatform::purifyHTML($output, true, true, [$filter]);
		
		} else {
			return $preview_message->getBodyTemplateFromContent('saved', 'text');
		}
	}
	
	function getTimeline($is_ascending=true) {
		$timeline = [
			$this,
		];
		
		if(($comments = DAO_Comment::getByContext(CerberusContexts::CONTEXT_DRAFT, $this->id)))
			$timeline = array_merge($timeline, $comments);
		
		usort($timeline, function($a, $b) use ($is_ascending) {
			if($a instanceof Model_MailQueue) {
				$a_time = intval($a->updated);
			} else if($a instanceof Model_Comment) {
				$a_time = intval($a->created);
			} else {
				$a_time = 0;
			}
			
			if($b instanceof Model_MailQueue) {
				$b_time = intval($b->updated);
			} else if($b instanceof Model_Comment) {
				$b_time = intval($b->created);
			} else {
				$b_time = 0;
			}
			
			if($a_time > $b_time) {
				return ($is_ascending) ? 1 : -1;
			} else if ($a_time < $b_time) {
				return ($is_ascending) ? -1 : 1;
			} else {
				return 0;
			}
		});
		
		return $timeline;
	}
	
	public function hasParam($key) {
		return array_key_exists($key, $this->params);
	}
	
	public function getParam($key, $default=null) {
		if($this->hasParam($key))
			return $this->params[$key];
		
		return $default;
	}
	
	public function removeParam($key) {
		unset($this->params[$key]);
	}
	
	public function removeParams(array $keys) {
		foreach($keys as $key)
			$this->removeParam($key);
	}
	
	public function getMessageProperties() {
		$properties = [
			'draft_id' => $this->id,
			'to' => $this->getParam('to'),
			'cc' => $this->getParam('cc'),
			'bcc' => $this->getParam('bcc'),
			'subject' => $this->getParam('subject'),
			'content' => $this->getParam('content'),
			'content_format' => $this->getParam('format'),
		];
		
		if($this->type == self::TYPE_TRANSACTIONAL) {
			if($this->hasParam('from'))
				$properties['from'] = $this->getParam('from');
			
			if($this->hasParam('from_personal'))
				$properties['from_personal'] = $this->getParam('from_personal');
			
			if($this->hasParam('reply_to'))
				$properties['reply_to'] = $this->getParam('reply_to');
			
			if($this->hasParam('return_path'))
				$properties['return_path'] = $this->getParam('return_path');
			
		} else {
			if($this->worker_id)
				$properties['worker_id'] = $this->worker_id;
			
			if($this->ticket_id)
				$properties['ticket_id'] = $this->ticket_id;
			
			if($this->token)
				$properties['token'] = $this->token;
			
			if($this->hasParam('is_forward'))
				$properties['is_forward'] = $this->getParam('is_forward');
			
			if($this->hasParam('in_reply_message_id'))
				$properties['message_id'] = $this->getParam('in_reply_message_id');
			
			if($this->hasParam('is_autoreply'))
				$properties['is_autoreply'] = $this->getParam('is_autoreply');
			
			if($this->hasParam('is_broadcast'))
				$properties['is_broadcast'] = $this->getParam('is_broadcast');
			
			if($this->hasParam('options_dont_send'))
				$properties['dont_send'] = $this->getParam('options_dont_send');
			
			if($this->hasParam('custom_fields'))
				$properties['custom_fields'] = $this->getParam('custom_fields', []);
			
			if($this->hasParam('custom_fieldset_deletes'))
				$properties['custom_fieldset_deletes'] = $this->getParam('custom_fieldset_deletes', []);
			
			if($this->hasParam('context_links'))
				$properties['context_links'] = $this->getParam('context_links', []);
			
			if($this->hasParam('org_id'))
				$properties['org_id'] = $this->getParam('org_id');
			
			if($this->hasParam('org_name'))
				$properties['org_id'] = DAO_ContactOrg::lookup($this->getParam('org_name'), true);
			
			if($this->hasParam('status_id'))
				$properties['status_id'] = $this->getParam('status_id');
			
			if($this->hasParam('group_id'))
				$properties['group_id'] = $this->getParam('group_id');
			
			if($this->hasParam('bucket_id'))
				$properties['bucket_id'] = $this->getParam('bucket_id');
			
			if($this->hasParam('owner_id'))
				$properties['owner_id'] = $this->getParam('owner_id');
			
			if($this->hasParam('watcher_ids'))
				$properties['watcher_ids'] = $this->getParam('watcher_ids');
			
			if($this->hasParam('ticket_reopen'))
				$properties['ticket_reopen'] = $this->getParam('ticket_reopen');
		}
		
		if($this->hasParam('html_template_id'))
			$properties['html_template_id'] = $this->getParam('html_template_id');
		
		if($this->hasParam('options_gpg_encrypt'))
			$properties['gpg_encrypt'] = $this->getParam('options_gpg_encrypt');
		
		if($this->hasParam('options_gpg_sign'))
			$properties['gpg_sign'] = $this->getParam('options_gpg_sign');
		
		if($this->hasParam('file_ids')) {
			$properties['forward_files'] = $this->getParam('file_ids', []);
			$properties['link_forward_files'] = true;
		}
		
		if($this->hasParam('send_at'))
			$properties['send_at'] = $this->getParam('send_at');
		
		if($this->hasParam('headers')) {
			$headers = $this->getParam('headers');

			// A From: (or Sender:) override must be one of our configured sender addresses
			if(is_array($headers)) {
				foreach($headers as $header_key => $header_val) {
					if(!in_array(strtolower(trim(strval($header_key))), ['from', 'sender']))
						continue;

					if(
						!is_string($header_val)
						|| !($address = CerberusMail::parseRfcAddress($header_val))
						|| !DAO_Address::isLocalAddress($address['email'])
					)
						unset($headers[$header_key]);
				}
			}

			$properties['headers'] = $headers;
		}

		return $properties;
	}
	
	public function send(?string &$error=null) : array|false {
		$success = false;
		
		// Determine the type of message
		switch($this->type) {
			case Model_MailQueue::TYPE_COMPOSE:
				$success = $this->_sendCompose($error);
				break;
				
			case Model_MailQueue::TYPE_TRANSACTIONAL:
				$success = $this->_sendTransactional($error);
				break;
				
			case Model_MailQueue::TYPE_TICKET_FORWARD:
			case Model_MailQueue::TYPE_TICKET_REPLY:
				$success = $this->_sendTicketReply($error);
				break;
		}
		
		return $success;
	}
	
	private function _sendCompose(?string &$error=null) : array|false {
		$automation_properties = [];
		
		// Changing the outgoing message through an automation
		AutomationTrigger_MailSend::trigger($this, $automation_properties);
		
		$properties = $this->getMessageProperties();
		
		foreach($automation_properties as $k => $v)
			$properties[$k] = $v;
		
		return CerberusMail::compose($properties, $error);
	}
	
	private function _sendTransactional(?string &$error=null) : array|false {
		$automation_properties = [];
		
		// Changing the outgoing message through an automation
		AutomationTrigger_MailSend::trigger($this, $automation_properties);
		
		$properties = $this->getMessageProperties();
		
		foreach($automation_properties as $k => $v)
			$properties[$k] = $v;
		
		return CerberusMail::sendTransactional($properties, $error);
	}
	
	private function _sendTicketReply(?string &$error=null) : array|false {
		$automation_properties = [];

		// The message being replied to must be on this draft's ticket
		if(
			($in_reply_message_id = $this->getParam('in_reply_message_id', 0))
			&& ($in_reply_message = DAO_Message::get($in_reply_message_id))
			&& $in_reply_message->ticket_id != $this->ticket_id
		) {
			$error = 'The message being replied to is not on this ticket.';
			return false;
		}

		// Changing the outgoing message through an automation
		AutomationTrigger_MailSend::trigger($this, $automation_properties);
		
		$properties = $this->getMessageProperties();
		
		if('save' == $this->getParam('reply_mode'))
			$properties['dont_send'] = true;
		
		foreach($automation_properties as $k => $v)
			$properties[$k] = $v;
		
		return CerberusMail::sendTicketReply($properties, $error);
	}
	
	public function beforeEditingCustomFields(array &$custom_field_values) {
		$ticket_custom_fields = DAO_CustomField::getByContext(CerberusContexts::CONTEXT_TICKET);
		
		foreach($this->params['custom_fields'] as $field_id => $field_value) {
			if(!array_key_exists($field_id, $ticket_custom_fields))
				continue;
			
			switch($ticket_custom_fields[$field_id]->type) {
				case Model_CustomField::TYPE_CURRENCY:
					if(!($currency = DAO_Currency::get($ticket_custom_fields[$field_id]->params['currency_id'] ?? 0)))
						break;
					
					$field_value = DevblocksPlatform::strParseDecimal($field_value, $currency->decimal_at);
					break;
				
				case Model_CustomField::TYPE_DECIMAL:
					$field_value = DevblocksPlatform::strParseDecimal($field_value, $ticket_custom_fields[$field_id]->params['decimal_at'] ?? 0);
					break;
			}
			
			$custom_field_values[$field_id] = $field_value;
		}
	}
};

class View_MailQueue extends C4_AbstractView implements IAbstractView_Subtotals, IAbstractView_QuickSearch {
	const DEFAULT_ID = 'mail_queue';

	function __construct() {
		$translate = DevblocksPlatform::getTranslationService();
	
		$this->id = self::DEFAULT_ID;
		$this->name = $translate->_('Mail Queue');
		$this->renderLimit = 25;
		$this->renderSortBy = SearchFields_MailQueue::UPDATED;
		$this->renderSortAsc = false;

		$this->view_columns = [
			SearchFields_MailQueue::HINT_TO,
			SearchFields_MailQueue::TYPE,
			SearchFields_MailQueue::WORKER_ID,
			SearchFields_MailQueue::IS_QUEUED,
			SearchFields_MailQueue::QUEUE_DELIVERY_DATE,
			SearchFields_MailQueue::QUEUE_FAILS,
			SearchFields_MailQueue::UPDATED,
		];
		
		$this->addColumnsHidden([
			SearchFields_MailQueue::TICKET_ID,
			SearchFields_MailQueue::VIRTUAL_WORKER_SEARCH,
		]);

		$this->doResetCriteria();
	}
	
	/**
	 * @return array|false
	 * @throws Exception_DevblocksDatabaseQueryTimeout
	 */
	protected function _getData() {
		return DAO_MailQueue::search(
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
		
		$this->_lazyLoadCustomFieldsIntoObjects($objects, 'SearchFields_MailQueue');
		
		return $objects;
	}
	
	function getDataAsObjects($ids=null, &$total=null) {
		return $this->_getDataAsObjects('DAO_MailQueue', $ids, $total);
	}
	
	function getDataSample($size) {
		return $this->_doGetDataSample('DAO_MailQueue', $size);
	}

	function getSubtotalFields() {
		$all_fields = $this->getParamsAvailable(true);
		
		$fields = [];

		if(is_array($all_fields))
		foreach($all_fields as $field_key => $field_model) {
			$pass = false;
			
			switch($field_key) {
				// DAO
				case SearchFields_MailQueue::TYPE:
				case SearchFields_MailQueue::WORKER_ID:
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
		$context = CerberusContexts::CONTEXT_DRAFT;

		if(!array_key_exists($column, $fields))
			return [];
		
		switch($column) {
			case SearchFields_MailQueue::TYPE:
				$label_map = array(
					'mail.compose' => 'Compose',
					'mail.transactional' => 'Transactional',
					'ticket.reply' => 'Reply',
					'ticket.forward' => 'Forward',
				);
				$counts = $this->_getSubtotalCountForStringColumn($context, $column, $label_map);
				break;

			case SearchFields_MailQueue::WORKER_ID:
				$label_map = [];
				$workers = DAO_Worker::getAll();
				foreach($workers as $worker_id => $worker)
					$label_map[$worker_id] = $worker->getName();
				$counts = $this->_getSubtotalCountForStringColumn($context, $column, $label_map, 'in', 'worker_id[]');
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
		return 'name';
	}
	
	function getQuickSearchFields() {
		$search_fields = SearchFields_MailQueue::getFields();
		
		$fields = array(
			'id' =>
				array(
					'type' => DevblocksSearchCriteria::TYPE_NUMBER,
					'options' => array('param_key' => SearchFields_MailQueue::ID),
					'examples' => [
						['type' => 'chooser', 'context' => CerberusContexts::CONTEXT_DRAFT, 'q' => ''],
					]
				),
			'name' =>
				array(
					'type' => DevblocksSearchCriteria::TYPE_TEXT,
					'options' => array('param_key' => SearchFields_MailQueue::NAME, 'match' => DevblocksSearchCriteria::OPTION_TEXT_PARTIAL),
				),
			'to' => 
				array(
					'type' => DevblocksSearchCriteria::TYPE_TEXT,
					'options' => array('param_key' => SearchFields_MailQueue::HINT_TO, 'match' => DevblocksSearchCriteria::OPTION_TEXT_PREFIX),
				),
			'is.queued' =>
				array(
					'type' => DevblocksSearchCriteria::TYPE_BOOL,
					'options' => array('param_key' => SearchFields_MailQueue::IS_QUEUED),
				),
			'queue.fails' =>
				array(
					'type' => DevblocksSearchCriteria::TYPE_NUMBER,
					'options' => array('param_key' => SearchFields_MailQueue::QUEUE_FAILS),
				),
			'queue.deliverAt' =>
				array(
					'type' => DevblocksSearchCriteria::TYPE_DATE,
					'options' => array('param_key' => SearchFields_MailQueue::QUEUE_DELIVERY_DATE),
				),
			'ticket.id' =>
				array(
					'type' => DevblocksSearchCriteria::TYPE_CONTEXT,
					'type_options' => [
						'context' => CerberusContexts::CONTEXT_TICKET,
					],
					'options' => array('param_key' => SearchFields_MailQueue::TICKET_ID),
					'examples' => [
						['type' => 'chooser', 'context' => CerberusContexts::CONTEXT_TICKET, 'q' => ''],
					]
				),
			'token' =>
				array(
					'type' => DevblocksSearchCriteria::TYPE_TEXT,
					'options' => array('param_key' => SearchFields_MailQueue::TOKEN),
				),
			'type' =>
				array(
					'type' => DevblocksSearchCriteria::TYPE_TEXT,
					'options' => array('param_key' => SearchFields_MailQueue::TYPE, 'match' => DevblocksSearchCriteria::OPTION_TEXT_PARTIAL),
					'examples' => [
						'mail.compose',
						'mail.transactional',
						'ticket.forward',
						'ticket.reply',
					]
				),
			'updated' => 
				array(
					'type' => DevblocksSearchCriteria::TYPE_DATE,
					'options' => array('param_key' => SearchFields_MailQueue::UPDATED),
				),
			'worker' => 
				array(
					'type' => DevblocksSearchCriteria::TYPE_VIRTUAL,
					'options' => array('param_key' => SearchFields_MailQueue::VIRTUAL_WORKER_SEARCH),
					'examples' => [
						['type' => 'search', 'context' => CerberusContexts::CONTEXT_WORKER, 'q' => ''],
					]
				),
			'worker.id' => 
				array(
					'type' => DevblocksSearchCriteria::TYPE_NUMBER,
					'options' => array('param_key' => SearchFields_MailQueue::WORKER_ID),
					'examples' => [
						['type' => 'chooser', 'context' => CerberusContexts::CONTEXT_WORKER, 'q' => 'isDisabled:n'],
					]
				),
		);
		
		// Add searchable custom fields
		
		$fields = self::_appendFieldsFromQuickSearchContext(CerberusContexts::CONTEXT_DRAFT, $fields, null);
		
		// Add is_sortable
		
		$fields = self::_setSortableQuickSearchFields($fields, $search_fields);
		
		// Sort by keys
		
		ksort($fields);
		
		return $fields;
	}
	
	function getParamFromQuickSearchFieldTokens($field, $tokens) {
		switch($field) {
			case 'worker':
				return DevblocksSearchCriteria::getVirtualQuickSearchParamFromTokens($field, $tokens, SearchFields_MailQueue::VIRTUAL_WORKER_SEARCH);
			
			default:
				$search_fields = $this->getQuickSearchFields();
				return DevblocksSearchCriteria::getParamFromQueryFieldTokens($field, $tokens, $search_fields);
		}
	}

	function render() {
		$this->_sanitize();
		
		$tpl = DevblocksPlatform::services()->template();
		
		$tpl->assign('id', $this->id);
		$tpl->assign('view', $this);

		$label_map_type = [
			'mail.compose' => 'Compose',
			'mail.transactional' => 'Transactional',
			'ticket.reply' => 'Reply',
			'ticket.forward' => 'Forward',
		];
		$tpl->assign('label_map_type', $label_map_type);
		
		// Data
		$results = $this->getData();
		$tpl->assign('results', $results);
		
		// (ACL) Censor rows the active worker can't read, but keep them in the counts
		$readable = array_fill_keys(array_keys($results[0]), false);
		
		if($readable && is_array($privs = Context_Draft::isReadableByActor(array_keys($readable), CerberusApplication::getActiveWorker())))
			$readable = array_replace($readable, array_intersect_key(array_map(fn($priv) => true === $priv, $privs), $readable));
		
		$tpl->assign('readable', $readable);
		
		$tpl->assign('view_template', 'devblocks:cerberusweb.core::mail/queue/view.tpl');
		$tpl->display('devblocks:cerberusweb.core::internal/views/subtotals_and_view.tpl');
	}

	function renderCriteriaParam($param) {
		$field = $param->field;
		$values = !is_array($param->value) ? array($param->value) : $param->value;

		switch($field) {
			case SearchFields_MailQueue::IS_QUEUED:
				$this->_renderCriteriaParamBoolean($param);
				break;
			
			case SearchFields_MailQueue::TYPE:
				$label_map = SearchFields_MailQueue::getLabelsForKeyValues($field, $values);
				$this->_renderCriteriaParamString($param, $label_map);
				break;
				
			case SearchFields_MailQueue::WORKER_ID:
				$this->_renderCriteriaParamWorker($param);
				break;
				
			default:
				parent::renderCriteriaParam($param);
				break;
		}
	}
	
	function renderVirtualCriteria($param) : void {
		$key = $param->field;
		
		switch($key) {
			case SearchFields_MailQueue::VIRTUAL_WORKER_SEARCH:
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

	function getFields() {
		return SearchFields_MailQueue::getFields();
	}
	
	function doSetCriteria($field, $oper, $value) {
		$criteria = null;

		switch($field) {
			case SearchFields_MailQueue::TYPE:
			case SearchFields_MailQueue::HINT_TO:
			case SearchFields_MailQueue::NAME:
			case SearchFields_MailQueue::TOKEN:
				$criteria = $this->_doSetCriteriaString($field, $oper, $value);
				break;
				
			case SearchFields_MailQueue::ID:
			case SearchFields_MailQueue::TICKET_ID:
			case SearchFields_MailQueue::QUEUE_FAILS:
				$criteria = new DevblocksSearchCriteria($field,$oper,$value);
				break;
				
			case SearchFields_MailQueue::QUEUE_DELIVERY_DATE:
			case SearchFields_MailQueue::UPDATED:
				$criteria = $this->_doSetCriteriaDate($field, $oper);
				break;
				
			case SearchFields_MailQueue::IS_QUEUED:
				$bool = DevblocksPlatform::importGPC($_POST['bool'] ?? null, 'integer',1);
				$criteria = new DevblocksSearchCriteria($field,$oper,$bool);
				break;
				
			case SearchFields_MailQueue::WORKER_ID:
				$worker_id = DevblocksPlatform::importGPC($_POST['worker_id'] ?? null, 'array',[]);
				$criteria = new DevblocksSearchCriteria($field,$oper,$worker_id);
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

class Context_Draft extends Extension_DevblocksContext implements IDevblocksContextPeek, IDevblocksContextProfile {
	const ID = 'cerberusweb.contexts.mail.draft';
	const URI = 'draft';
	
	static function isReadableByActor($models, $actor) {
		// Ticket drafts are readable by anyone who can read the ticket; compose drafts by members of their
		// group; other drafts only by their owner (and admins)

		if(!($actor = CerberusContexts::polymorphActorToDictionary($actor)))
			return CerberusContexts::denyEverything($models);

		if(CerberusContexts::isActorAnAdmin($actor))
			return CerberusContexts::allowEverything($models);

		if(!($dicts = CerberusContexts::polymorphModelsToDictionaries($models, CerberusContexts::CONTEXT_DRAFT)))
			return CerberusContexts::denyEverything($models);

		$results = array_fill_keys(array_keys($dicts), false);
		$ticket_drafts = [];

		foreach($dicts as $id => $dict) {
			$ticket_id = intval($dict->ticket_id ?? 0);

			// The draft's owner can always read it
			if($actor->_context == CerberusContexts::CONTEXT_WORKER && $actor->id == $dict->worker_id) {
				$results[$id] = true;

			// Ticket drafts follow the ticket's group permissions
			} else if($ticket_id) {
				$ticket_drafts[$ticket_id][] = $id;

			// Compose drafts follow the group they're being sent from
			} else if(
				Model_MailQueue::TYPE_COMPOSE == ($dict->type ?? null)
				&& $actor->_context == CerberusContexts::CONTEXT_WORKER
				&& ($group_id = intval(is_array($dict->params) ? ($dict->params['group_id'] ?? 0) : 0))
			) {
				$results[$id] = ($worker = DAO_Worker::get($actor->id)) && $worker->isGroupMember($group_id);
			}
		}

		if($ticket_drafts) {
			$privs = Context_Ticket::isReadableByActor(array_keys($ticket_drafts), $actor);

			foreach($ticket_drafts as $ticket_id => $draft_ids) {
				$is_readable = is_array($privs) ? !empty($privs[$ticket_id]) : (true === $privs);

				foreach($draft_ids as $draft_id)
					$results[$draft_id] = $is_readable;
			}
		}

		if(is_array($models)) {
			return $results;
		} else {
			return array_shift($results);
		}
	}
	
	static function isWriteableByActor($models, $actor) {
		// Admins and owner can modify
		
		if(!($actor = CerberusContexts::polymorphActorToDictionary($actor)))
			return CerberusContexts::denyEverything($models);
		
		// Admins can do whatever they want
		if(CerberusContexts::isActorAnAdmin($actor))
			return CerberusContexts::allowEverything($models);
		
		if(!($dicts = CerberusContexts::polymorphModelsToDictionaries($models, CerberusContexts::CONTEXT_DRAFT)))
			return CerberusContexts::denyEverything($models);
		
		$results = [];
		
		foreach($dicts as $id => $dict) {
			$is_writeable = false;
			
			if($actor->_context == CerberusContexts::CONTEXT_WORKER && $actor->id == $dict->worker_id)
				$is_writeable = true;
			
			$results[$id] = $is_writeable;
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
	
	function getDaoClass() {
		return 'DAO_MailQueue';
	}
	
	function getSearchClass() {
		return 'SearchFields_MailQueue';
	}
	
	function getViewClass() {
		return 'View_MailQueue';
	}
	
	function profileGetUrl($context_id) {
		$url_writer = DevblocksPlatform::services()->url();
		
		if(empty($context_id))
			return '';
	
		return $url_writer->writeNoProxy(sprintf('c=profiles&type=draft&id=%d', $context_id), true);
	}
	
	function profileGetFields($model=null) {
		$translate = DevblocksPlatform::getTranslationService();
		$properties = [];
		
		/* @var $model Model_MailQueue */
		
		if(is_null($model))
			$model = new Model_MailQueue();
		
		$properties['is_queued'] = array(
			'label' => mb_ucfirst($translate->_('mail_queue.is_queued')),
			'type' => Model_CustomField::TYPE_CHECKBOX,
			'value' => $model->is_queued,
		);
		
		$properties['name'] = array(
			'label' => mb_ucfirst($translate->_('common.name')),
			'type' => Model_CustomField::TYPE_LINK,
			'value' => $model->id,
			'params' => [
				'context' => self::ID,
			],
		);
		
		$properties['id'] = array(
			'label' => DevblocksPlatform::translate('common.id'),
			'type' => Model_CustomField::TYPE_NUMBER,
			'value' => $model->id,
		);
		
		$properties['queue_fails'] = array(
			'label' => mb_ucfirst($translate->_('mail_queue.queue_fails')),
			'type' => Model_CustomField::TYPE_NUMBER,
			'value' => $model->queue_fails,
		);
		
		$properties['queue_delivery_date'] = array(
			'label' => mb_ucfirst($translate->_('mail_queue.queue_delivery_date')),
			'type' => Model_CustomField::TYPE_DATE,
			'value' => $model->queue_delivery_date,
		);
		
		$properties['ticket_id'] = array(
			'label' => mb_ucfirst($translate->_('common.ticket')),
			'type' => Model_CustomField::TYPE_LINK,
			'value' => $model->ticket_id,
			'params' => [
				'context' => CerberusContexts::CONTEXT_TICKET,
			],
		);
		
		$properties['token'] = array(
			'label' => mb_ucfirst($translate->_('common.token')),
			'type' => Model_CustomField::TYPE_SINGLE_LINE,
			'value' => $model->token,
		);
		
		$properties['to'] = array(
			'label' => mb_ucfirst($translate->_('message.header.to')),
			'type' => Model_CustomField::TYPE_MULTI_LINE,
			'value' => $model->hint_to,
		);
		
		$properties['type'] = array(
			'label' => mb_ucfirst($translate->_('common.type')),
			'type' => Model_CustomField::TYPE_SINGLE_LINE,
			'value' => $model->type,
		);
		
		$properties['updated'] = array(
			'label' => mb_ucfirst($translate->_('common.updated')),
			'type' => Model_CustomField::TYPE_DATE,
			'value' => $model->updated,
		);
		
		$properties['worker_id'] = array(
			'label' => mb_ucfirst($translate->_('common.worker')),
			'type' => Model_CustomField::TYPE_LINK,
			'value' => $model->worker_id,
			'params' => [
				'context' => CerberusContexts::CONTEXT_WORKER,
			],
		);
		
		return $properties;
	}
	
	function getMeta($context_id) {
		if(null == ($draft = DAO_MailQueue::get($context_id)))
			return false;
		
		//$url = $this->profileGetUrl($context_id);
		//$friendly = DevblocksPlatform::strToPermalink($task->title);
		
// 		if(!empty($friendly))
// 			$url .= '-' . $friendly;
		
		return array(
			'id' => $context_id,
			'name' => $draft->name,
			'permalink' => '',
			'updated' => $draft->updated,
		);
	}
	
	function getRandom() {
		return DAO_MailQueue::random();
	}
	
	function getPropertyLabels(DevblocksDictionaryDelegate $dict) {
		$labels = $dict->_labels;
		$prefix = $labels['_label'];
		
		if(!empty($prefix)) {
			array_walk($labels, function(&$label, $key) use ($prefix) {
				$label = preg_replace(sprintf("#^%s #", preg_quote($prefix)), '', $label);
				
				// [TODO] Use translations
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
			'to',
			'name',
			'updated',
		];
	}
	
	function getContextIdFromAlias($alias) {
		// Is it a URI?
		if(false != ($model = DAO_MailQueue::getByToken($alias)))
			return $model->id;
		
		return null;
	}
	
	function getContext($object, &$token_labels, &$token_values, $prefix=null) {
		if(is_null($prefix))
			$prefix = 'Draft:';
		
		$translate = DevblocksPlatform::getTranslationService();

		// Polymorph
		if(is_numeric($object)) {
			$object = DAO_MailQueue::get($object);
		} elseif($object instanceof Model_MailQueue) {
			// It's what we want already.
			DevblocksPlatform::noop();
		} elseif(is_array($object)) {
			$object = Cerb_ORMHelper::recastArrayToModel($object, 'Model_MailQueue');
		} else {
			$object = null;
		}
		
		// Token labels
		$token_labels = array(
			'_label' => $prefix,
			'content' => $prefix.$translate->_('common.content'),
			'id' => $prefix.$translate->_('common.id'),
			'name' => $prefix.$translate->_('common.name'),
			'params' => $prefix.$translate->_('common.params'),
			'to' => $prefix.$translate->_('message.header.to'),
			'token' => $prefix.$translate->_('common.token'),
			'type' => $prefix.$translate->_('common.type'),
			'updated' => $prefix.$translate->_('common.updated'),
		);
		
		// Token types
		$token_types = array(
			'_label' => 'context_url',
			'content' => Model_CustomField::TYPE_MULTI_LINE,
			'id' => Model_CustomField::TYPE_NUMBER,
			'name' => Model_CustomField::TYPE_SINGLE_LINE,
			'params' => 'dictionary',
			'to' => Model_CustomField::TYPE_SINGLE_LINE,
			'token' => Model_CustomField::TYPE_SINGLE_LINE,
			'type' => Model_CustomField::TYPE_SINGLE_LINE,
			'updated' => Model_CustomField::TYPE_DATE,
		);
		
		// Token values
		$token_values = [];
		
		$token_values['_context'] = Context_Draft::ID;
		$token_values['_type'] = Context_Draft::URI;
		
		$token_values['_types'] = $token_types;
		$token_values['ticket__context'] = CerberusContexts::CONTEXT_TICKET;
		
		if($object) {
			$token_values['_loaded'] = true;
			$token_values['_label'] = $object->name;
			$token_values['id'] = $object->id;
			$token_values['name'] = $object->name;
			$token_values['params'] = $object->params;
			$token_values['to'] = $object->hint_to;
			$token_values['token'] = $object->token;
			$token_values['type'] = $object->type;
			$token_values['updated'] = $object->updated;
			
			$token_values['ticket_id'] = $object->ticket_id;
			$token_values['worker_id'] = $object->worker_id;
			
			// Synthesize `custom_fields_uri` for easier comparisons
			if(array_key_exists('custom_fields', $token_values['params']) && is_array($token_values['params']['custom_fields'])) {
				$ticket_custom_fields = DAO_CustomField::getByContext(CerberusContexts::CONTEXT_TICKET);
				
				$token_values['params']['custom_fields_uri'] = 
					array_combine(
						array_map(
							function($id) use ($ticket_custom_fields) {
								if(array_key_exists($id, $ticket_custom_fields))
									return $ticket_custom_fields[$id]->uri;
								return $id;
							},
							array_keys($token_values['params']['custom_fields'])
						),
						$token_values['params']['custom_fields']
					);
			}
			
			// Synthesize `message_custom_fields_uri` for easier comparisons
			if(array_key_exists('message_custom_fields', $token_values['params']) && is_array($token_values['params']['message_custom_fields'])) {
				$message_custom_fields = DAO_CustomField::getByContext(CerberusContexts::CONTEXT_MESSAGE);
				
				$token_values['params']['message_custom_fields_uri'] = 
					array_combine(
						array_map(
							function($id) use ($message_custom_fields) {
								if(array_key_exists($id, $message_custom_fields))
									return $message_custom_fields[$id]->uri;
								return $id;
							},
							array_keys($token_values['params']['message_custom_fields'])
						),
						$token_values['params']['message_custom_fields']
					);
			}
			
			// Deprecated
			$token_values['subject'] = $object->name;
			
			// Custom fields
			$token_values = $this->_importModelCustomFieldsAsValues($object, $token_values);
			
			$url_writer = DevblocksPlatform::services()->url();
			
			// URL
			$token_values['record_url'] = $url_writer->writeNoProxy(sprintf("c=profiles&type=draft&id=%d", $object->id));
			$token_values['ticket_url'] = $url_writer->writeNoProxy(sprintf("c=profiles&type=ticket&id=%d", $object->ticket_id), true) . '#draft' . $object->id;
		}
		
		// Worker
		$merge_token_labels = [];
		$merge_token_values = [];
		CerberusContexts::getContext(CerberusContexts::CONTEXT_WORKER, null, $merge_token_labels, $merge_token_values, '', true);

		CerberusContexts::merge(
			'worker_',
			$prefix.'Worker:',
			$merge_token_labels,
			$merge_token_values,
			$token_labels,
			$token_values
		);
		
		return true;
	}
	
	function getKeyToDaoFieldMap() {
		return [
			'id' => DAO_MailQueue::ID,
			'is_queued' => DAO_MailQueue::IS_QUEUED,
			'links' => '_links',
			'queue_delivery_date' => DAO_MailQueue::QUEUE_DELIVERY_DATE,
			'queue_fails' => DAO_MailQueue::QUEUE_FAILS,
			'name' => DAO_MailQueue::NAME,
			'to' => DAO_MailQueue::HINT_TO,
			'ticket_id' => DAO_MailQueue::TICKET_ID,
			'token' => DAO_MailQueue::TOKEN,
			'type' => DAO_MailQueue::TYPE,
			'updated' => DAO_MailQueue::UPDATED,
			'worker_id' => DAO_MailQueue::WORKER_ID,
		];
	}
	
	function getKeyMeta($with_dao_fields=true) {
		$keys = parent::getKeyMeta($with_dao_fields);
		
		$keys['params'] = [
			'key' => 'params',
			'is_immutable' => false,
			'is_required' => false,
			'notes' => 'JSON-encoded key/value object',
			'type' => 'object',
			'_reference' => [
				'params (mail.compose)' => [
					'bcc' => 'The `Bcc:` recipients',
					'bucket_id' => 'The [bucket](/docs/records/types/bucket/) ID to move the ticket to',
					'cc' => 'The `Cc:` recipients',
					'content' => 'The message content',
					'custom_fields' => 'An object with custom field IDs as keys and their values',
					'custom_fields_uri' => 'A read-only object with custom field URIs as keys and their values',
					'format' => '`parsedown` (Markdown), or blank for plaintext',
					'file_ids' => 'An array of [attachment](/docs/records/types/attachment/) IDs',
					'group_id' => 'The [group](/docs/records/types/group/) ID to move the ticket to',
					'headers' => 'An array of email headers to set, with header names as keys',
					'html_template_id' => 'An optional [HTML template](/docs/records/types/html_template/) ID if `format` is `parsedown`',
					'message_custom_fields' => 'An object with message custom field IDs as keys and their values',
					'message_custom_fields_uri' => 'A read-only object with message custom field URIs as keys and their values',
					'options_gpg_encrypt' => '`1` to enable PGP encryption, `0` (or omit) to disable',
					'options_gpg_sign' => '`1` to enable PGP signatures, `0` (or omit) to disable',
					'org_id' => 'The [org](/docs/records/types/org/) ID to assign',
					'org_name' => 'The [org](/docs/records/types/org/) name to assign',
					'owner_id' => 'The [worker](/docs/records/types/worker/) ID to assign',
					'send_at' => 'The optional timestamp to deliver the message at',
					'status_id' => '`0` (open), `1` (waiting), `2` (closed)',
					'subject' => 'The message `Subject:`',
					'ticket_reopen' => 'When the status is waiting or closed, the timestamp to reopen at',
					'to' => 'The `To:` recipients',
				],
				'params (mail.transactional)' => [
					'bcc' => 'The `Bcc:` recipients',
					'cc' => 'The `Cc:` recipients',
					'content' => 'The message content',
					'file_ids' => 'An array of [attachment](/docs/records/types/attachment/) IDs',
					'format' => '`parsedown` (Markdown), or blank for plaintext',
					'from' => 'The `From:` sender (uses system default if omitted)',
					'from_personal' => 'The personal `From:` sender (uses system default if omitted)',
					'headers' => 'An array of email headers to set, with header names as keys',
					'html_template_id' => 'An optional [HTML template](/docs/records/types/html_template/) ID if `format` is `parsedown`',
					'options_gpg_encrypt' => '`1` to enable PGP encryption, `0` (or omit) to disable',
					'options_gpg_sign' => '`1` to enable PGP signatures, `0` (or omit) to disable',
					'reply_to' => 'The optional `Reply-To:`',
					'return_path' => 'The optional `Return-Path:`',
					'subject' => 'The message `Subject:`',
					'to' => 'The `To:` recipients',
				],
				'params (ticket.reply / ticket.forward)' => [
					'bcc' => 'The `Bcc:` recipients',
					'bucket_id' => 'The [bucket](/docs/records/types/bucket/) ID to move the ticket to',
					'cc' => 'The `Cc:` recipients',
					'content' => 'The message content',
					'custom_fields' => 'An object with custom field IDs as keys and their values',
					'custom_fields_uri' => 'A read-only object with custom field URIs as keys and their values',
					'file_ids' => 'An array of [attachment](/docs/records/types/attachment/) IDs',
					'format' => '`parsedown` (Markdown), or blank for plaintext',
					'group_id' => 'The [group](/docs/records/types/group/) ID to move the ticket to',
					'headers' => 'An array of email headers to set, with header names as keys',
					'html_template_id' => 'An optional [HTML template](/docs/records/types/html_template/) ID if `format` is `parsedown`',
					'in_reply_message_id' => 'The [message](/docs/records/types/message/) ID being responded to',
					'message_custom_fields' => 'An object with message custom field IDs as keys and their values',
					'message_custom_fields_uri' => 'A read-only object with message custom field URIs as keys and their values',
					'options_gpg_encrypt' => '`1` to enable PGP encryption, `0` (or omit) to disable',
					'options_gpg_sign' => '`1` to enable PGP signatures, `0` (or omit) to disable',
					'owner_id' => 'The [worker](/docs/records/types/worker/) ID to assign',
					'send_at' => 'The optional timestamp to deliver the message at',
					'status_id' => '`0` (open), `1` (waiting), `2` (closed)',
					'subject' => 'The message `Subject:`',
					'ticket_reopen' => 'When the status is waiting or closed, the timestamp to reopen at',
					'to' => 'The `To:` recipients',
				],
			],
		];
		
		$keys['is_queued']['notes'] = "`1` for true, `0` for false";
		$keys['name']['notes'] = "The subject line of the draft message";
		$keys['ticket_id']['notes'] = "The ID of the [ticket](/docs/records/types/ticket/) for `ticket.reply` or `ticket.forward`";
		$keys['to']['notes'] = "The `To:` line of the draft message";
		$keys['token']['notes'] = "A random unique token for this draft, copied to the eventual message for tracing";
		$keys['type']['notes'] = "The type of draft: `mail.compose`, `mail.transactional`, `ticket.reply`, or `ticket.forward`";
		$keys['worker_id']['notes'] = "The ID of the [worker](/docs/records/types/worker/) who owns the draft";
		
		return $keys;
	}
	
	function getKeyAutocompleteSuggestions() : array {
		return [
			'type' => [
				Model_MailQueue::TYPE_TRANSACTIONAL,
				Model_MailQueue::TYPE_COMPOSE,
				Model_MailQueue::TYPE_TICKET_REPLY,
				Model_MailQueue::TYPE_TICKET_FORWARD,
			],
			'target__context' => self::getAutocompleteRecordTypes(),
		];
	}
	
	function getDaoFieldsFromKeyAndValue($key, $value, &$out_fields, $data, &$error) {
		switch(DevblocksPlatform::strLower($key)) {
			case 'params':
				if(!is_array($value)) {
					$error = 'must be an object.';
					return false;
				}
				
				// Normalize custom field keys (uri->id)
				if(array_key_exists('custom_fields', $value) && is_array($value['custom_fields'])) {
					$ticket_custom_fields = DAO_CustomField::getByContext(CerberusContexts::CONTEXT_TICKET);
					$ticket_custom_fields_by_uri = array_column($ticket_custom_fields, 'id', 'uri');
					
					$value['custom_fields'] = array_combine(
						array_map(
							function($key) use ($ticket_custom_fields_by_uri) {
								if(!is_numeric($key) && array_key_exists($key, $ticket_custom_fields_by_uri))
									return $ticket_custom_fields_by_uri[$key];
								return $key;
							},
							array_keys($value['custom_fields']),
						),	
						$value['custom_fields']
					);
				}
				
				// Normalize message custom field keys (uri->id)
				if(array_key_exists('message_custom_fields', $value) && is_array($value['message_custom_fields'])) {
					$message_custom_fields = DAO_CustomField::getByContext(CerberusContexts::CONTEXT_MESSAGE);
					$message_custom_fields_by_uri = array_column($message_custom_fields, 'id', 'uri');
					
					$value['message_custom_fields'] = array_combine(
						array_map(
							function($key) use ($message_custom_fields_by_uri) {
								if(!is_numeric($key) && array_key_exists($key, $message_custom_fields_by_uri))
									return $message_custom_fields_by_uri[$key];
								return $key;
							},
							array_keys($value['message_custom_fields']),
						),
						$value['message_custom_fields']
					);
				}
				
				if(false == ($json = json_encode($value))) {
					$error = 'could not be JSON encoded.';
					return false;
				}
				
				$out_fields[DAO_MailQueue::PARAMS_JSON] = $json;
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
		
		$context = CerberusContexts::CONTEXT_DRAFT;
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
		if(empty($view_id))
			$view_id = 'chooser_'.str_replace('.','_',$this->id).time().mt_rand(0,9999);
		
		// View
		$defaults = C4_AbstractViewModel::loadFromClass($this->getViewClass());
		$defaults->id = $view_id;
		$defaults->is_ephemeral = true;

		$view = C4_AbstractViewLoader::getView($view_id, $defaults);
		$view->name = 'Drafts';
		
		$view->view_columns = array(
			SearchFields_MailQueue::HINT_TO,
			SearchFields_MailQueue::TYPE,
			SearchFields_MailQueue::WORKER_ID,
			SearchFields_MailQueue::IS_QUEUED,
			SearchFields_MailQueue::QUEUE_DELIVERY_DATE,
			SearchFields_MailQueue::QUEUE_FAILS,
			SearchFields_MailQueue::UPDATED,
		);
		
		$view->addColumnsHidden(array(
			SearchFields_MailQueue::TICKET_ID,
		));
		
		$view->renderSortBy = SearchFields_MailQueue::UPDATED;
		$view->renderSortAsc = false;
		$view->renderLimit = 10;
		$view->renderTemplate = 'contextlinks_chooser';
		return $view;
	}
	
	function getView($context=null, $context_id=null, $options=[], $view_id=null) {
		// [TODO]
		return NULL;
		
		$view_id = !empty($view_id) ? $view_id : str_replace('.','_',$this->id);
		
		$defaults = C4_AbstractViewModel::loadFromClass($this->getViewClass());
		$defaults->id = $view_id;

		$view = C4_AbstractViewLoader::getView($view_id, $defaults);
		$view->name = 'Drafts';
		
		$params_req = [];
		$view->addParamsRequired($params_req, true);
		
		$view->renderTemplate = 'context';
		return $view;
	}
	
	function renderPeekPopup($context_id = 0, $view_id = '', $edit = false) {
		$tpl = DevblocksPlatform::services()->template();
		$active_worker = CerberusApplication::getActiveWorker();
		$context = CerberusContexts::CONTEXT_DRAFT;
		
		$tpl->assign('view_id', $view_id);
		
		$draft = null;
		
		if($context_id) {
			if(false == ($draft = DAO_MailQueue::get($context_id)))
				DevblocksPlatform::dieWithHttpError(null, 404);
		}
		
		if(!$context_id || $edit) {
			if($draft) {
				if(!Context_Draft::isWriteableByActor($draft, $active_worker))
					DevblocksPlatform::dieWithHttpError(null, 403);
				
			} else {
				$draft = new Model_MailQueue();
			}
			
			$tpl->assign('draft', $draft);
			
			// Custom fields
			$custom_fields = DAO_CustomField::getByContext($context, false);
			$tpl->assign('custom_fields', $custom_fields);
			
			$custom_field_values = DAO_CustomFieldValue::getValuesByContextIds($context, $context_id);
			if(isset($custom_field_values[$context_id]))
				$tpl->assign('custom_field_values', $custom_field_values[$context_id]);
			
			$types = Model_CustomField::getTypes();
			$tpl->assign('types', $types);
			
			// View
			$tpl->assign('id', $context_id);
			$tpl->assign('view_id', $view_id);
			$tpl->display('devblocks:cerberusweb.core::internal/draft/peek_edit.tpl');
			
		} else {
			Page_Profiles::renderCard($context, $context_id, $draft);
		}
	}
};