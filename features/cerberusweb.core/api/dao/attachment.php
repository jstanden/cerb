<?php
/***********************************************************************
| Cerb(tm) developed by Webgroup Media, LLC.
|-----------------------------------------------------------------------
| All source code & content (c) Copyright 2002-2019, Webgroup Media LLC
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

class DAO_Attachment extends Cerb_ORMHelper {
	const ID = 'id';
	const MIME_TYPE = 'mime_type';
	const NAME = 'name';
	const STORAGE_EXTENSION = 'storage_extension';
	const STORAGE_KEY = 'storage_key';
	const STORAGE_PROFILE_ID = 'storage_profile_id';
	const STORAGE_SHA1HASH = 'storage_sha1hash';
	const STORAGE_SIZE = 'storage_size';
	const UPDATED = 'updated';
	
	private function __construct() {}
	
	static function getFields() {
		$validation = DevblocksPlatform::services()->validation();
		
		$validation
			->addField(self::ID)
			->id()
			->setEditable(false)
			;
		$validation
			->addField(self::MIME_TYPE)
			->string()
			->setNotEmpty(true)
			;
		$validation
			->addField(self::NAME)
			->string()
			->setNotEmpty(true)
			->setRequired(true)
			;
		$validation
			->addField(self::STORAGE_EXTENSION)
			->string()
			->setEditable(false)
			;
		$validation
			->addField(self::STORAGE_KEY)
			->string()
			->setEditable(false)
			;
		$validation
			->addField(self::STORAGE_PROFILE_ID)
			->uint(4)
			->setEditable(false)
			;
		$validation
			->addField(self::STORAGE_SHA1HASH)
			->string()
			->setMaxLength(40)
			->setEditable(false)
			;
		$validation
			->addField(self::STORAGE_SIZE)
			->uint(4)
			->setEditable(false)
			;
		$validation
			->addField(self::UPDATED)
			->timestamp()
			;
		$validation
			->addField('_attach')
			->string()
			->setMaxLength('32 bits')
			;
		$validation
			->addField('_content')
			->string($validation::STRING_UTF8MB4)
			->setMaxLength('32 bits')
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
	
	public static function create($fields) {
		$db = DevblocksPlatform::services()->database();
		
		$sql = "INSERT INTO attachment () VALUES ()";
		if(!($db->ExecuteMaster($sql)))
			return false;
		$id = $db->LastInsertId();
		
		CerberusContexts::checkpointCreations(CerberusContexts::CONTEXT_ATTACHMENT, $id);
		
		self::update($id, $fields);
		
		return $id;
	}
	
	public static function update($ids, $fields, $check_deltas=true) {
		if(!is_array($ids))
			$ids = [$ids];
		
		// Send events
		if($check_deltas) {
			CerberusContexts::checkpointChanges(CerberusContexts::CONTEXT_ATTACHMENT, $ids);
		}
		
		if(!isset($fields[self::UPDATED]))
			$fields[self::UPDATED] = time();
		
		self::_updateAbstract(Context_Attachment::ID, $ids, $fields);
		self::_updateAttach($ids, $fields);
		self::_updateContent($ids, $fields);
		
		if(array_key_exists(self::NAME, $fields))
			$fields[self::NAME] = DevblocksPlatform::services()->string()->strPrintable($fields[self::NAME]);
		
		self::_update($ids, 'attachment', $fields);
		
		// Log the context update
		if($check_deltas) {
			DevblocksPlatform::markContextChanged(CerberusContexts::CONTEXT_ATTACHMENT, $ids);
		}
	}
	
	private static function _updateAttach($ids, &$fields) {
		if(!is_array($ids))
			$ids = [$ids];
		
		if(!isset($fields['_attach']))
			return;
		
		$links_json = $fields['_attach'];
		unset($fields['_attach']);
		
		if(!(@$links = json_decode($links_json)))
			return;
		
		if(is_array($links))
		foreach($links as $link) {
			$link_context = $link_id = null;
			$is_unlink = false;
			
			if(!is_string($link))
				continue;
			
				if(DevblocksPlatform::strStartsWith($link, ['-'])) {
					$is_unlink = true;
					$link = ltrim($link, '-');
				}
			
			list($link_context, $link_id) = array_pad(explode(':', $link, 2), 2, null);
			
			if(!($link_context_ext = Extension_DevblocksContext::getByAlias($link_context, false)))
				continue;
			
			if($is_unlink) {
				DAO_Attachment::unattach($link_context_ext->id, $link_id, $ids);
			} else {
				DAO_Attachment::addLinks($link_context_ext->id, $link_id, $ids);
			}
		}
	}
	
	private static function _updateContent($ids, &$fields) {
		if(!isset($fields['_content']))
			return false;
			
		$content = $fields['_content'] ?? null;
		unset($fields['_content']);
		
		$mime_type = DevblocksPlatform::strLower($fields[DAO_Attachment::MIME_TYPE] ?? null);
		
		// If an automation resource
		if('application/vnd.cerb.uri' == $mime_type) {
			if(DevblocksPlatform::strStartsWith($content, 'cerb:')) {
				$fields[DAO_Attachment::MIME_TYPE] = '';
				
				if(!($uri_parts = DevblocksPlatform::services()->ui()->parseURI($content)))
					return false;
				
				if(!CerberusContexts::isSameContext($uri_parts['context'], CerberusContexts::CONTEXT_AUTOMATION_RESOURCE))
					return false;
				
				if(!($resource = DAO_AutomationResource::getByToken($uri_parts['context_id'])))
					return false;
				
				// Stream the automation resource to attachment storage
				
				$fp_read = DevblocksPlatform::getTempFile();
				$fp_read_file = DevblocksPlatform::getTempFileInfo($fp_read);
				
				if(!($resource->getFileContents($fp_read)))
					return false;
				
				$fields[DAO_Attachment::MIME_TYPE] = $resource->mime_type;
				$fields[DAO_Attachment::STORAGE_SHA1HASH] = sha1_file($fp_read_file);
				
				foreach($ids as $id) {
					fseek($fp_read, 0);
					Storage_Attachments::put($id, $fp_read);
				}
				
				fclose($fp_read);
			}
			
		} else { 
			// If base64 encoded
			if(DevblocksPlatform::strStartsWith($content, 'data:')) {
				if(false !== ($idx = strpos($content, ';base64,'))) {
					$content = base64_decode(substr($content, $idx + strlen(';base64,')));
				}
			}
			
			$fields[self::STORAGE_SHA1HASH] = sha1($content);
			
			foreach($ids as $id) {
				Storage_Attachments::put($id, $content);
			}
		}
		
		return true;
	}
	
	static public function onBeforeUpdateByActor($actor, &$fields, $id=null, &$error=null) {
		$context = CerberusContexts::CONTEXT_ATTACHMENT;
		
		if(!self::_onBeforeUpdateByActorCheckContextPrivs($actor, $context, $id, $error))
			return false;
		
		// A worker must be able to modify every record a file is attached to or detached from
		if(
			isset($fields['_attach'])
			&& ($actor_dict = CerberusContexts::polymorphActorToDictionary($actor))
			&& CerberusContexts::CONTEXT_WORKER == $actor_dict->_context
		) {
			$links = json_decode($fields['_attach'] ?? '', true);
			
			if(is_array($links)) {
				foreach($links as $link) {
					if(!is_string($link))
						continue;
					
					list($link_context, $link_id) = array_pad(explode(':', ltrim($link, '-'), 2), 2, null);
					
					if(!($link_context_ext = Extension_DevblocksContext::getByAlias($link_context, false)))
						continue;
					
					if(!CerberusContexts::isWriteableByActor($link_context_ext->id, intval($link_id), $actor)) {
						$error = DevblocksPlatform::translate('error.core.no_acl.edit');
						return false;
					}
				}
			}
		}
		
		return true;
	}
	
	/**
	 *
	 * @param integer $id
	 * @return Model_Attachment
	 */
	public static function get($id) {
		if(empty($id))
			return null;
		
		$items = self::getWhere(sprintf("%s = %d",
			self::ID,
			$id
		));
		
		if(isset($items[$id]))
			return $items[$id];
			
		return NULL;
	}
	
	/**
	 * @param string $where
	 * @param string $sortBy
	 * @param bool $sortAsc
	 * @param int $limit
	 * @return Model_Attachment[]
	 */
	static function getWhere($where=null, $sortBy=null, $sortAsc=true, $limit=0) {
		$db = DevblocksPlatform::services()->database();
		
		list($where_sql, $sort_sql, $limit_sql) = self::_getWhereSQL($where, $sortBy, $sortAsc, $limit);
		
		// SQL
		$sql = "SELECT id,name,mime_type,storage_size,storage_extension,storage_key,storage_profile_id,storage_sha1hash,updated ".
			"FROM attachment ".
			$where_sql.
			$sort_sql.
			$limit_sql
		;
		$rs = $db->QueryReader($sql);
		
		return self::_getObjectsFromResult($rs);
	}
	
	private static function _getObjectsFromResult($rs) {
		$objects = [];
		
		if(!($rs instanceof mysqli_result))
			return false;
		
		while($row = mysqli_fetch_assoc($rs)) {
			$object = new Model_Attachment();
			$object->id = intval($row['id']);
			$object->name = $row['name'];
			$object->mime_type = $row['mime_type'];
			$object->storage_size = intval($row['storage_size']);
			$object->storage_extension = $row['storage_extension'];
			$object->storage_key = $row['storage_key'];
			$object->storage_profile_id = $row['storage_profile_id'];
			$object->storage_sha1hash = $row['storage_sha1hash'];
			$object->updated = intval($row['updated']);
			$objects[$object->id] = $object;
		}
		
		mysqli_free_result($rs);
		
		return $objects;
	}
	
	static function setLinks($context, $context_id, $file_ids) {
		$db = DevblocksPlatform::services()->database();
		
		$sql = sprintf("DELETE FROM attachment_link WHERE context = %s AND context_id = %d",
			$db->qstr($context),
			$context_id
		);
		$db->ExecuteMaster($sql);
		
		return self::addLinks($context, $context_id, $file_ids);
	}

	/**
	 * Like setLinks(), but caller-supplied files are only linked if the actor can
	 * already download them. Files already on the record are kept as-is.
	 */
	static function setLinksByActor($context, $context_id, $file_ids, $actor) {
		$file_ids = array_unique(array_filter(DevblocksPlatform::sanitizeArray(is_array($file_ids) ? $file_ids : [$file_ids], 'int')));
		$existing_ids = $context_id ? array_keys(self::getByContextIds($context, $context_id)) : [];

		$new_ids = array_diff($file_ids, $existing_ids);

		$allowed_ids = array_merge(
			array_intersect($file_ids, $existing_ids),
			$new_ids ? Context_Attachment::filterDownloadableByActor($new_ids, $actor) : []
		);

		return self::setLinks($context, $context_id, $allowed_ids);
	}

	static function unattach($context, $context_id, $file_ids) {
		$db = DevblocksPlatform::services()->database();
		
		if(!is_array($file_ids))
			$file_ids = [$file_ids];
		
		$file_ids = DevblocksPlatform::sanitizeArray($file_ids, 'int');
		
		if(empty($file_ids))
			return;
		
		$sql = sprintf("DELETE FROM attachment_link WHERE context = %s AND context_id = %d AND attachment_id IN (%s)",
			$db->qstr($context),
			$context_id,
			implode(',', $file_ids)
		);
		$db->ExecuteMaster($sql);
		
		return true;
	}
	
	static function deleteLinks($context, $context_ids) {
		$db = DevblocksPlatform::services()->database();
		
		if(!is_array($context_ids))
			$context_ids = [$context_ids];
		
		$context_ids = DevblocksPlatform::sanitizeArray($context_ids, 'int');
		
		if(empty($context_ids))
			return;
		
		$sql = sprintf("DELETE FROM attachment_link WHERE context = %s AND context_id IN (%s)",
			$db->qstr($context),
			implode(',', $context_ids)
		);
		$db->ExecuteMaster($sql);
	}
	
	static function addLinks($context, $context_id, $file_ids) {
		$db = DevblocksPlatform::services()->database();
		
		if(!is_array($file_ids))
			$file_ids = [$file_ids];
		
		$values = [];
		
		foreach($file_ids as $file_id) {
			$values[] = sprintf("(%s, %d, %d)",
				$db->qstr($context),
				$context_id,
				$file_id
			);
		}
		
		if(empty($values))
			return;
			
		$sql = sprintf("REPLACE INTO attachment_link (context, context_id, attachment_id) VALUES %s",
			implode(',', $values)
		);
		return (false !== $db->ExecuteMaster($sql));
	}
	
	static function getLinks($file_id, $only_contexts=null, $limit=0) {
		$db = DevblocksPlatform::services()->database();
		$contexts = [];
		
		$sql = sprintf("SELECT context, context_id FROM attachment_link WHERE attachment_id = %d",
			$file_id
		);
		
		if(is_array($only_contexts) && !empty($only_contexts)) {
			$sql .= sprintf(" AND context IN (%s)",
				implode(',', $db->qstrArray($only_contexts))
			);
		}
		
		if($limit) {
			$sql .= sprintf(" LIMIT %d", $limit);
		}
		
		$results = $db->GetArrayMaster($sql);
		
		foreach($results as $row) {
			if(!isset($contexts[$row['context']]))
				$contexts[$row['context']] = [];
			
			$contexts[$row['context']][] = $row['context_id'];
		}
		
		return $contexts;
	}
	
	static function getLinkCounts($context_id) {
		$db = DevblocksPlatform::services()->database(); 
		
		$results = $db->GetArrayMaster(sprintf("SELECT count(context_id) AS hits, context FROM attachment_link WHERE attachment_id = %d GROUP BY context",
			$context_id
		));
		
		if(!$results)
			return [];
		
		return array_column($results, 'hits', 'context');
	}
	
	static function getByContextIds($context, $context_ids, $merged=true, $limit=0) {
		if(!is_array($context_ids))
			$context_ids = [$context_ids];

		$context_ids = DevblocksPlatform::sanitizeArray($context_ids, 'int', ['nonzero']);
		
		if(empty($context) || empty($context_ids))
			return [];
		
		$db = DevblocksPlatform::services()->database();
		
		$results = self::getWhere(
			sprintf("id in (SELECT attachment_id FROM attachment_link WHERE context = %s AND context_id IN (%s))",
				$db->qstr($context),
				implode(',', $context_ids)
			),
			null,
			true,
			$limit
		);
		
		if($merged) {
			return $results;
			
		} else {
			$files = $results;
			
			$sql = sprintf("SELECT attachment_id, context_id FROM attachment_link WHERE context = %s AND context_id IN (%s)",
				$db->qstr($context),
				implode(',', $context_ids)
			);
			$link_results = $db->GetArrayReader($sql);
			$results = [];
			
			foreach($link_results as $row) {
				if(!isset($results[$row['context_id']]))
					$results[$row['context_id']] = [];
				
				$results[$row['context_id']][$row['attachment_id']] = $files[$row['attachment_id']];
			}
			
			return $results;
		}
	}
	
	static function getBySha1Hash($sha1_hash, $file_size=null, $file_type=null, $file_name=null) {
		$db = DevblocksPlatform::services()->database();
		
		if(empty($sha1_hash) || $sha1_hash == 'da39a3ee5e6b4b0d3255bfef95601890afd80709')
			return null;
		
		$wheres = [];
		
		if($file_size)
			$wheres[] = sprintf("AND storage_size=%d", $file_size);
		
		if($file_type)
			$wheres[] = sprintf("AND mime_type=%s", $db->qstr($file_type));
		
		if($file_name)
			$wheres[] = sprintf("AND name=%s", $db->qstr($file_name));
		
		$sql = sprintf("SELECT id ".
			"FROM attachment ".
			"WHERE storage_sha1hash=%s ".
			"%s ".
			"ORDER BY id ".
			"LIMIT 1",
			$db->qstr($sha1_hash),
			($wheres ? implode(' ', $wheres) : '')
		);
		
		return $db->GetOneReader($sql);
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
		
		$update->markInProgress();
		
		$change_fields = [];
		$custom_fields = [];
		$deleted = false;

		if(is_array($do))
		foreach($do as $k => $v) {
			switch($k) {
				case 'mime_type':
					$change_fields[DAO_Attachment::MIME_TYPE] = $v;
					break;
					
				case 'delete':
					$deleted = true;
					break;
					
				default:
					// Custom fields
					if(DevblocksPlatform::strStartsWith($k, 'cf_')) {
						$custom_fields[substr($k,3)] = $v;
					}
			}
		}
	
		if($deleted) {
			CerberusContexts::logActivityRecordDelete(CerberusContexts::CONTEXT_ATTACHMENT, $ids);
			
			DAO_Attachment::delete($ids);
			
		} else {
			CerberusContexts::checkpointChanges(CerberusContexts::CONTEXT_ATTACHMENT, $ids);
			
			DAO_Attachment::update($ids, $change_fields, false);
			
			// Custom Fields
			C4_AbstractView::_doBulkSetCustomFields(CerberusContexts::CONTEXT_ATTACHMENT, $custom_fields, $ids);
			
			// Scheduled behavior
			if(isset($do['behavior']))
				C4_AbstractView::_doBulkScheduleBehavior(CerberusContexts::CONTEXT_ATTACHMENT, $do['behavior'], $ids);
			
			DevblocksPlatform::markContextChanged(CerberusContexts::CONTEXT_ATTACHMENT, $ids);
		}
		
		$update->markCompleted();
		return true;
	}
	
	static function maint() {
		$db = DevblocksPlatform::services()->database();
		$logger = DevblocksPlatform::services()->log();
		
		// Delete attachments where links=0 and created > 1h
		// This also cleans up temporary attachment uploads from the file chooser.
		// If any of these queries fail, we need to stop immediately
		
		if(false === ($results = $db->GetArrayMaster("SELECT id FROM attachment WHERE id NOT IN (SELECT attachment_id FROM attachment_link) AND id NOT IN (SELECT to_context_id FROM context_link WHERE to_context = 'cerberusweb.contexts.attachment') AND updated < UNIX_TIMESTAMP() - 86400 LIMIT 500"))) {
			$logger->error('[Maint] Failed to select unlinked attachments to purge.');
			return false;
		}
		
		if(($count = count($results))) {
			// Batch the deletion
			foreach(array_chunk(array_column($results, 'id'), 250) as $ids) {
				DAO_Attachment::delete($ids);
			}
		}
		
		$logger->info('[Maint] Purged ' . $count . ' attachment records.');
	}
	
	static function count($context, $context_id) {
		$db = DevblocksPlatform::services()->database();
		$query = null;
		
		if(!($context_ext = Extension_DevblocksContext::get(CerberusContexts::CONTEXT_ATTACHMENT)))
			return 0;
		
		switch($context) {
			case CerberusContexts::CONTEXT_TICKET:
				//$query = sprintf("(on.msgs:(ticket.id:%d) OR on.comments:(on.ticket:(id:%d)) OR on.comments:(on.msgs:(ticket.id:%d)))", $context_id, $context_id, $context_id);
				$sql = sprintf(
					"SELECT COUNT(1) FROM (".
					"SELECT attachment_id FROM attachment_link WHERE context = 'cerberusweb.contexts.message' AND context_id IN (SELECT m.id FROM message m INNER JOIN ticket t ON (m.ticket_id = t.id) INNER JOIN address a ON (m.address_id = a.id) WHERE (m.ticket_id = %d)) ".
					"UNION ".
					"SELECT attachment_id FROM attachment_link WHERE context = 'cerberusweb.contexts.comment' AND context_id IN (SELECT comment.id FROM comment WHERE ((context = 'cerberusweb.contexts.ticket' AND context_id IN (SELECT t.id FROM ticket t  WHERE (t.id = %d))))) ".
					"UNION ".
					"SELECT attachment_id FROM attachment_link WHERE context = 'cerberusweb.contexts.comment' AND context_id IN (SELECT comment.id FROM comment WHERE ((context = 'cerberusweb.contexts.message' AND context_id IN (SELECT m.id FROM message m INNER JOIN ticket t ON (m.ticket_id = t.id) INNER JOIN address a ON (m.address_id = a.id) WHERE (m.ticket_id = %d)))))".
					") S",
					$context_id,
					$context_id,
					$context_id
				);
				return $db->GetOneReader($sql);
				
			default:
				if(!($manifest = Extension_DevblocksContext::get($context, false)))
					break;
				
				if(!($aliases = Extension_DevblocksContext::getAliasesForContext($manifest)))
					break;
				
				$query = sprintf("on.comments:(on.%s:(id:%d))", $aliases['uri'], $context_id);
				break;
		}
		
		if(empty($query))
			return 0;
		
		if(!($view = $context_ext->getTempView()))
			return 0;
		
		$view->addParamsWithQuickSearch($query, true);
		$view->renderPage = 0;
		$view->renderTotal = true;
		
		$query_parts = DAO_Attachment::getSearchQueryComponents([], $view->getParams());
		
		$sql = "SELECT count(a.id) ".
			$query_parts['join'] .
			$query_parts['where']
			;
		
		return $db->GetOneReader($sql);
	}
	
	static function delete($ids) {
		$db = DevblocksPlatform::services()->database();
		
		if(!is_array($ids)) $ids = [$ids];
		$ids = DevblocksPlatform::sanitizeArray($ids, 'int');
		
		if(empty($ids)) return false;

		if(false === Storage_Attachments::delete($ids))
			return FALSE;
		
		// Delete links
		$db->ExecuteMaster(sprintf("DELETE FROM attachment_link WHERE attachment_id IN (%s)", implode(',', $ids)));
		
		// Delete DB manifests
		$sql = sprintf("DELETE FROM attachment WHERE id IN (%s)", implode(',', $ids));
		$db->ExecuteMaster($sql);
	}
	
	public static function random() {
		return self::_getRandom('attachment');
	}
	
	public static function getSearchQueryComponents($columns, $params, $sortBy=null, $sortAsc=null) {
		$fields = SearchFields_Attachment::getFields();
		
		list(,$wheres) = parent::_parseSearchParams($params, [], 'SearchFields_Attachment', $sortBy);
		
		$select_sql = sprintf('SELECT a.id AS %s ',
			SearchFields_Attachment::ID
		);
		
		$join_sql = "FROM attachment a ";
			
		$where_sql = "".
			(!empty($wheres) ? sprintf("WHERE %s ",implode(' AND ',$wheres)) : "WHERE 1 ");
			
		$sort_sql = self::_buildSortClause($sortBy, $sortAsc, $fields, $select_sql, 'SearchFields_Attachment');
		
		$result = array(
			'primary_table' => 'a',
			'select' => $select_sql,
			'join' => $join_sql,
			'where' => $where_sql,
			'sort' => $sort_sql,
		);
		
		return $result;
	}
	
	/**
	 *
	 * @param string[] $columns
	 * @param DevblocksSearchCriteria[] $params
	 * @param integer $limit
	 * @param integer $page
	 * @param string $sortBy
	 * @param boolean $sortAsc
	 * @param boolean $withCounts
	 * @return array|false
	 * @throws Exception_DevblocksDatabaseQueryTimeout
	 */
	static function search($columns, $params, $limit=10, $page=0, $sortBy=null, $sortAsc=null, $withCounts=true) {
		// Build search queries
		$query_parts = self::getSearchQueryComponents([],$params,$sortBy,$sortAsc);

		$select_sql = $query_parts['select'];
		$join_sql = $query_parts['join'];
		$where_sql = $query_parts['where'];
		$sort_sql = $query_parts['sort'];
		
		$results = self::_searchWithTimeout(
			SearchFields_Attachment::ID,
			$select_sql,
			$join_sql,
			$where_sql,
			$sort_sql,
			$page,
			$limit,
			$withCounts
		);
		
		$models = CerberusContexts::getModels(
			CerberusContexts::CONTEXT_ATTACHMENT,
			array_column(
				$results[0],
				SearchFields_Attachment::ID
			)
		);
		
		foreach($results[0] as $id => $result) {
			if(null != ($model = $models[$id] ?? null)) { /* @var Model_Attachment $model */
				$result[SearchFields_Attachment::ID] = $model->id;
				$result[SearchFields_Attachment::NAME] = $model->name;
				$result[SearchFields_Attachment::MIME_TYPE] = $model->mime_type;
				$result[SearchFields_Attachment::STORAGE_SIZE] = $model->storage_size;
				$result[SearchFields_Attachment::STORAGE_EXTENSION] = $model->storage_extension;
				$result[SearchFields_Attachment::STORAGE_KEY] = $model->storage_key;
				$result[SearchFields_Attachment::STORAGE_PROFILE_ID] = $model->storage_profile_id;
				$result[SearchFields_Attachment::STORAGE_SHA1HASH] = $model->storage_sha1hash;
				$result[SearchFields_Attachment::UPDATED] = $model->updated;
				
				$results[0][$id] = array_merge($result, $results[0][$id]);
			}
		}
		
		return $results;
	}
};

class SearchFields_Attachment extends DevblocksSearchFields {
	const ID = 'a_id';
	const NAME = 'a_name';
	const MIME_TYPE = 'a_mime_type';
	const STORAGE_SIZE = 'a_storage_size';
	const STORAGE_EXTENSION = 'a_storage_extension';
	const STORAGE_KEY = 'a_storage_key';
	const STORAGE_PROFILE_ID = 'a_storage_profile_id';
	const STORAGE_SHA1HASH = 'a_storage_sha1hash';
	const UPDATED = 'a_updated';
	
	const VIRTUAL_BUNDLE_SEARCH = '*_bundle_search';
	const VIRTUAL_CONTEXT_LINK = '*_context_link';
	const VIRTUAL_HAS_FIELDSET = '*_has_fieldset';
	const VIRTUAL_ON = '*_on';
	
	static private $_fields = null;
	
	static function getPrimaryKey() {
		return 'a.id';
	}
	
	static function getCustomFieldContextKeys() {
		return array(
			CerberusContexts::CONTEXT_ATTACHMENT => new DevblocksSearchFieldContextKeys('a.id', self::ID),
		);
	}
	
	static function getWhereSQL(DevblocksSearchCriteria $param) {
		switch($param->field) {
			case self::VIRTUAL_BUNDLE_SEARCH:
				$sql = sprintf("SELECT attachment_id FROM attachment_link WHERE context = %s AND context_id IN (%s)",
					Cerb_ORMHelper::qstr(CerberusContexts::CONTEXT_FILE_BUNDLE),
					'%s'
				);
				return self::_getWhereSQLFromVirtualSearchSqlField($param, CerberusContexts::CONTEXT_FILE_BUNDLE, $sql, 'a.id');
			
			case self::VIRTUAL_CONTEXT_LINK:
				return self::_getWhereSQLFromContextLinksField($param, CerberusContexts::CONTEXT_ATTACHMENT, self::getPrimaryKey());
				
			case self::VIRTUAL_HAS_FIELDSET:
				return self::_getWhereSQLFromFieldset($param, CerberusContexts::CONTEXT_ATTACHMENT, self::getPrimaryKey());
				
			case self::VIRTUAL_ON:
				return self::_getWhereSQLFromAttachmentLinks($param, self::getPrimaryKey());
				
			default:
				if(DevblocksPlatform::strStartsWith($param->field, 'cf_')) {
					return self::_getWhereSQLFromCustomFields($param);
				} else {
					return $param->getWhereSQL(self::getFields(), self::getPrimaryKey());
				}
		}
	}
	
	static private function _getWhereSQLFromAttachmentLinks(DevblocksSearchCriteria $param, $pkey) {
		// Handle nested quick search filters first
		if($param->operator == DevblocksSearchCriteria::OPER_CUSTOM) {
			list($alias, $query) = array_pad(explode(':', $param->value, 2), 2, null);
			
			if(empty($alias) || (false == ($ext = Extension_DevblocksContext::getByAlias(str_replace('.', ' ', $alias), true))))
				return;
			
			if(false == ($view = $ext->getTempView()))
				return;
			
			$view->addParamsWithQuickSearch($query, true);
			$view->renderPage = 0;
			
			$params = $view->getParams();
			
			if(false == ($dao_class = $ext->getDaoClass()) || !class_exists($dao_class))
				return;
			
			if(false == ($search_class = $ext->getSearchClass()) || !class_exists($search_class))
				return;
			
			if(false == ($primary_key = $search_class::getPrimaryKey()))
				return;
			
			$query_parts = $dao_class::getSearchQueryComponents(array(), $params);
			
			$query_parts['select'] = sprintf("SELECT %s ", $primary_key);
			
			$sql = 
				$query_parts['select']
				. $query_parts['join']
				. $query_parts['where']
				. $query_parts['sort']
				;
			
			return sprintf("%s IN (SELECT attachment_id FROM attachment_link WHERE context = %s AND context_id IN (%s)) ",
				$pkey,
				Cerb_ORMHelper::qstr($ext->id),
				$sql
			);
		}
		
		if(!in_array($param->operator, [DevblocksSearchCriteria::OPER_TRUE, DevblocksSearchCriteria::OPER_IS_NOT_NULL])) {
			if(empty($param->value) || !is_array($param->value))
				$param->operator = DevblocksSearchCriteria::OPER_IS_NULL;
		}
		
		$where_contexts = [];
		
		if(is_array($param->value))
		foreach($param->value as $context_data) {
			list($context, $context_id) = array_pad(explode(':', $context_data, 2), 2, null);
	
			if(empty($context))
				return;
			
			if(!isset($where_contexts[$context]))
				$where_contexts[$context] = [];
			
			if($context_id)
				$where_contexts[$context][] = $context_id;
		}
		
		switch($param->operator) {
			case DevblocksSearchCriteria::OPER_TRUE:
			case DevblocksSearchCriteria::OPER_IS_NOT_NULL:
				return sprintf("EXISTS (SELECT 1 FROM attachment_link WHERE attachment_link.attachment_id=%s) ",
					$pkey
				);
				break;
				
			case DevblocksSearchCriteria::OPER_IS_NULL:
				return sprintf("NOT EXISTS (SELECT 1 FROM attachment_link WHERE attachment_link.attachment_id=%s) ",
					$pkey
				);
				break;
				
			case DevblocksSearchCriteria::OPER_IN:
				$where_sqls = [];
				
				foreach($where_contexts as $context => $ids) {
					$ids = DevblocksPlatform::sanitizeArray($ids, 'integer');
					
					$where_sqls[] = sprintf("%s IN (SELECT attachment_id FROM attachment_link WHERE context = %s %s) ",
						$pkey,
						Cerb_ORMHelper::qstr($context),
						(!empty($ids) ? (sprintf("AND context_id IN (%s)", implode(',', $ids))) : '')
					);
				}
				
				if(!empty($where_sqls))
					return sprintf('(%s)', implode(' OR ', $where_sqls));
				
				break;
		}
	}
	
	static function getFieldForSubtotalKey($key, $context, array $query_fields, array $search_fields, $primary_key) {
		switch($key) {
		}
		
		return parent::getFieldForSubtotalKey($key, $context, $query_fields, $search_fields, $primary_key);
	}
	
	static function getLabelsForKeyValues($key, $values) {
		switch($key) {
			case SearchFields_Attachment::ID:
				$models = DAO_Attachment::getIds($values);
				return array_column(DevblocksPlatform::objectsToArrays($models), 'name', 'id');
				break;
				
			case SearchFields_Attachment::STORAGE_EXTENSION:
				$extensions = Extension_DevblocksStorageEngine::getAll(false);
				return array_column(DevblocksPlatform::objectsToArrays($extensions), 'name', 'id');
				break;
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
		
		$columns = array(
			self::ID => new DevblocksSearchField(self::ID, 'a', 'id', $translate->_('attachment.id'), Model_CustomField::TYPE_NUMBER, true),
			self::NAME => new DevblocksSearchField(self::NAME, 'a', 'name', $translate->_('common.name'), Model_CustomField::TYPE_SINGLE_LINE, true),
			self::MIME_TYPE => new DevblocksSearchField(self::MIME_TYPE, 'a', 'mime_type', $translate->_('attachment.mime_type'), Model_CustomField::TYPE_SINGLE_LINE, true),
			self::STORAGE_SIZE => new DevblocksSearchField(self::STORAGE_SIZE, 'a', 'storage_size', $translate->_('common.size'), Model_CustomField::TYPE_NUMBER, true),
			self::STORAGE_EXTENSION => new DevblocksSearchField(self::STORAGE_EXTENSION, 'a', 'storage_extension', $translate->_('common.storage_extension'), Model_CustomField::TYPE_SINGLE_LINE, true),
			self::STORAGE_KEY => new DevblocksSearchField(self::STORAGE_KEY, 'a', 'storage_key', $translate->_('common.storage_key'), Model_CustomField::TYPE_SINGLE_LINE, true),
			self::STORAGE_PROFILE_ID => new DevblocksSearchField(self::STORAGE_PROFILE_ID, 'a', 'storage_profile_id', $translate->_('common.storage_profile_id'), Model_CustomField::TYPE_NUMBER, true),
			self::STORAGE_SHA1HASH => new DevblocksSearchField(self::STORAGE_SHA1HASH, 'a', 'storage_sha1hash', $translate->_('attachment.storage_sha1hash'), Model_CustomField::TYPE_SINGLE_LINE, true),
			self::UPDATED => new DevblocksSearchField(self::UPDATED, 'a', 'updated', $translate->_('common.updated'), Model_CustomField::TYPE_DATE, true),

			self::VIRTUAL_BUNDLE_SEARCH => new DevblocksSearchField(self::VIRTUAL_BUNDLE_SEARCH, '*', 'bundle_search', null, null),
			self::VIRTUAL_CONTEXT_LINK => new DevblocksSearchField(self::VIRTUAL_CONTEXT_LINK, '*', 'context_link', $translate->_('common.links'), null, false),
			self::VIRTUAL_HAS_FIELDSET => new DevblocksSearchField(self::VIRTUAL_HAS_FIELDSET, '*', 'has_fieldset', $translate->_('common.fieldset'), null, false),
			self::VIRTUAL_ON => new DevblocksSearchField(self::VIRTUAL_ON, '*', 'on', $translate->_('common.on'), null, false),
		);
		
		// Custom fields with fieldsets
		
		$custom_columns = DevblocksSearchField::getCustomSearchFieldsByContexts(array_keys(self::getCustomFieldContextKeys()));
		
		if(is_array($custom_columns))
			$columns = array_merge($columns, $custom_columns);
		
		// Sort by label (translation-conscious)
		DevblocksPlatform::sortObjects($columns, 'db_label');

		return $columns;
	}
};

class Model_Attachment extends DevblocksRecordModel {
	public $id;
	public $name;
	public $mime_type = '';
	public $storage_extension;
	public $storage_key;
	public $storage_size = 0;
	public $storage_profile_id;
	public $storage_sha1hash;
	public $updated;
	
	public function getFileContents(&$fp=null) {
		return Storage_Attachments::get($this, $fp);
	}
};

class Storage_Attachments extends Extension_DevblocksStorageSchema {
	const ID = 'cerberusweb.storage.schema.attachments';
	
	public static function getActiveStorageProfile() {
		return DAO_DevblocksExtensionPropertyStore::get(self::ID, 'active_storage_profile', 'devblocks.storage.engine.disk');
	}

	function render() {
		$tpl = DevblocksPlatform::services()->template();
		
		$tpl->assign('active_storage_profile', $this->getParam('active_storage_profile', 'devblocks.storage.engine.disk'));
		$tpl->assign('archive_storage_profile', $this->getParam('archive_storage_profile', 'devblocks.storage.engine.disk'));
		$tpl->assign('archive_after_days', $this->getParam('archive_after_days', 7));
		
		$tpl->display("devblocks:cerberusweb.core::configuration/section/storage_profiles/schemas/attachments/render.tpl");
	}
	
	function renderConfig() {
		$tpl = DevblocksPlatform::services()->template();
		
		$tpl->assign('active_storage_profile', $this->getParam('active_storage_profile', 'devblocks.storage.engine.disk'));
		$tpl->assign('archive_storage_profile', $this->getParam('archive_storage_profile', 'devblocks.storage.engine.disk'));
		$tpl->assign('archive_after_days', $this->getParam('archive_after_days', 7));
		
		$tpl->display("devblocks:cerberusweb.core::configuration/section/storage_profiles/schemas/attachments/config.tpl");
	}
	
	function saveConfig() {
		$active_storage_profile = DevblocksPlatform::importGPC($_POST['active_storage_profile'] ?? null, 'string','');
		$archive_storage_profile = DevblocksPlatform::importGPC($_POST['archive_storage_profile'] ?? null, 'string','');
		$archive_after_days = DevblocksPlatform::importGPC($_POST['archive_after_days'] ?? null, 'integer',0);
		
		if(!empty($active_storage_profile))
			$this->setParam('active_storage_profile', $active_storage_profile);
		
		if(!empty($archive_storage_profile))
			$this->setParam('archive_storage_profile', $archive_storage_profile);

		$this->setParam('archive_after_days', $archive_after_days);
		
		return true;
	}
	
	/**
	 * @param $object
	 * @param resource $fp
	 * @return mixed
	 */
	public static function get($object, &$fp=null) {
		if($object instanceof Model_Attachment) {
			// Do nothing
		} elseif(is_numeric($object)) {
			$object = DAO_Attachment::get($object);
		} else {
			$object = null;
		}

		if(empty($object))
			return false;
		
		$key = $object->storage_key;
		$profile = !empty($object->storage_profile_id) ? $object->storage_profile_id : $object->storage_extension;
		
		if(false === ($storage = DevblocksPlatform::getStorageService($profile)))
			return false;
			
		return $storage->get('attachments', $key, $fp);
	}
	
	/**
	 * @param int $id
	 * @param string|resource $contents
	 * @param Model_DevblocksStorageProfile|int $profile
	 * @return bool|void
	 */
	public static function put($id, $contents, $profile=null) {
		if(empty($profile)) {
			$profile = self::getActiveStorageProfile();
		}
		
		$profile_id = 0;
		
		if($profile instanceof Model_DevblocksStorageProfile) {
			$profile_id = $profile->id;
		} elseif(is_numeric($profile)) {
			$profile_id = intval($profile);
		}

		$storage = DevblocksPlatform::getStorageService($profile);

		if(is_string($contents)) {
			$storage_size = strlen($contents);
		} else if(is_resource($contents)) {
			$stats = fstat($contents);
			$storage_size = $stats['size'];
		} else {
			return false;
		}
		
		// Save to storage
		if(false === ($storage_key = $storage->put('attachments', $id, $contents)))
			return false;
		
		// Update storage key
		DAO_Attachment::update($id, array(
			DAO_Attachment::STORAGE_EXTENSION => $storage->manifest->id,
			DAO_Attachment::STORAGE_PROFILE_ID => $profile_id,
			DAO_Attachment::STORAGE_KEY => $storage_key,
			DAO_Attachment::STORAGE_SIZE => $storage_size,
		));
		
		return $storage_key;
	}
	
	/**
	 * @param int[] $ids
	 * @return bool
	 */
	public static function delete($ids) {
		if(!is_array($ids))
			$ids = [$ids];
		
		$db = DevblocksPlatform::services()->database();
		
		$ids = DevblocksPlatform::sanitizeArray($ids, 'int');
		
		$sql = sprintf("SELECT storage_extension, storage_key, storage_profile_id FROM attachment WHERE id IN (%s)", implode(',',$ids));
		
		if(!($rs = $db->QueryReader($sql)))
			return false;
		
		// Delete the physical files
		
		while($row = mysqli_fetch_assoc($rs)) {
			$profile = !empty($row['storage_profile_id']) ? $row['storage_profile_id'] : $row['storage_extension'];
			
			if(null != ($storage = DevblocksPlatform::getStorageService($profile)))
				if(false === $storage->delete('attachments', $row['storage_key']))
					return false;
		}
		
		mysqli_free_result($rs);
		
		return true;
	}
	
	public function getStats() {
		return $this->_stats('attachment');
	}
	
	public static function archive($stop_time=null) {
		$db = DevblocksPlatform::services()->database();
		
		// Params
		$src_profile = DAO_DevblocksStorageProfile::get(DAO_DevblocksExtensionPropertyStore::get(self::ID, 'active_storage_profile'));
		$dst_profile = DAO_DevblocksStorageProfile::get(DAO_DevblocksExtensionPropertyStore::get(self::ID, 'archive_storage_profile'));
		$archive_after_days = DAO_DevblocksExtensionPropertyStore::get(self::ID, 'archive_after_days');
		
		if(empty($src_profile) || empty($dst_profile))
			return;
		
		if(json_encode($src_profile) == json_encode($dst_profile))
			return;
		
		// Find inactive attachments
		$sql = sprintf("SELECT attachment.id, attachment.storage_extension, attachment.storage_key, attachment.storage_profile_id, attachment.storage_size ".
			"FROM attachment ".
			"WHERE attachment.updated < %d ".
			"AND (attachment.storage_extension = %s AND attachment.storage_profile_id = %d) ".
			"ORDER BY attachment.id ASC ".
			"LIMIT 500",
				time()-(86400*$archive_after_days),
				$db->qstr($src_profile->extension_id),
				$src_profile->id
		);
		$rs = $db->QueryReader($sql);
		
		if(!($rs instanceof mysqli_result))
			return false;
		
		while($row = mysqli_fetch_assoc($rs)) {
			self::_migrate($dst_profile, $row);

			if(time() > $stop_time)
				return;
		}
	}
	
	public static function unarchive($stop_time=null) {
		// We don't want to unarchive attachment content under any condition
		/*
		$db = DevblocksPlatform::services()->database();

		// Params
		$dst_profile = DAO_DevblocksStorageProfile::get(DAO_DevblocksExtensionPropertyStore::get(self::ID, 'active_storage_profile'));
		$archive_after_days = DAO_DevblocksExtensionPropertyStore::get(self::ID, 'archive_after_days');
		
		if(empty($dst_profile))
			return;
		
		// Find active attachments
		$sql = sprintf("SELECT attachment.id, attachment.storage_extension, attachment.storage_key, attachment.storage_profile_id, attachment.storage_size ".
			"FROM attachment ".
			"WHERE attachment.updated >= %d ".
			"AND NOT (attachment.storage_extension = %s AND attachment.storage_profile_id = %d) ".
			"ORDER BY attachment.id DESC ",
				time()-(86400*$archive_after_days),
				$db->qstr($dst_profile->extension_id),
				$dst_profile->id
		);
		$rs = $db->QueryReader($sql);
		
		if(!($rs instanceof mysqli_result))
			return false;
		
		while($row = mysqli_fetch_assoc($rs)) {
			self::_migrate($dst_profile, $row, true);

			if(time() > $stop_time)
				return;
		}
		*/
	}
	
	private static function _migrate($dst_profile, $row, $is_unarchive=false) {
		$logger = DevblocksPlatform::services()->log();
		
		$ns = 'attachments';
		
		$src_key = $row['storage_key'];
		$src_id = $row['id'];
		$src_size = $row['storage_size'];
		
		$src_profile = new Model_DevblocksStorageProfile();
		$src_profile->id = $row['storage_profile_id'];
		$src_profile->extension_id = $row['storage_extension'];
		
		if(empty($src_key) || empty($src_id)
			|| !$src_profile instanceof Model_DevblocksStorageProfile
			|| !$dst_profile instanceof Model_DevblocksStorageProfile
			)
			return;
		
		$src_engine = DevblocksPlatform::getStorageService(!empty($src_profile->id) ? $src_profile->id : $src_profile->extension_id);
		
		$logger->info(sprintf("[Storage] %s %s %d (%d bytes) from (%s) to (%s)...",
			(($is_unarchive) ? 'Unarchiving' : 'Archiving'),
			$ns,
			$src_id,
			$src_size,
			$src_profile->extension_id,
			$dst_profile->extension_id
		));

		// Do as quicker strings if under 1MB?
		$is_small = ($src_size < 1000000) ? true : false;
		
		// If smaller than 1MB, load into a variable
		if($is_small) {
			if(false === ($data = $src_engine->get($ns, $src_key))) {
				$logger->error(sprintf("[Storage] Error reading %s key (%s) from (%s)",
					$ns,
					$src_key,
					$src_profile->extension_id
				));
				return;
			}
		// Otherwise, allocate a temporary file handle
		} else {
			$fp_in = DevblocksPlatform::getTempFile();
			if(false === $src_engine->get($ns, $src_key, $fp_in)) {
				$logger->error(sprintf("[Storage] Error reading %s key (%s) from (%s)",
					$ns,
					$src_key,
					$src_profile->extension_id
				));
				return;
			}
		}

		if($is_small) {
			$loaded_size = strlen($data);
		} else {
			$stats_in = fstat($fp_in);
			$loaded_size = $stats_in['size'];
		}
		
		$logger->info(sprintf("[Storage] Loaded %d bytes of data from (%s)...",
			$loaded_size,
			$src_profile->extension_id
		));
		
		if($is_small) {
			if(false === ($dst_key = self::put($src_id, $data, $dst_profile))) {
				$logger->error(sprintf("[Storage] Error saving %s %d to (%s)",
					$ns,
					$src_id,
					$dst_profile->extension_id
				));
				unset($data);
				return;
			}
		} else {
			if(false === ($dst_key = self::put($src_id, $fp_in, $dst_profile))) {
				$logger->error(sprintf("[Storage] Error saving %s %d to (%s)",
					$ns,
					$src_id,
					$dst_profile->extension_id
				));
				
				if(is_resource($fp_in))
					fclose($fp_in);
				return;
			}
		}
		
		$logger->info(sprintf("[Storage] Saved %s %d to destination (%s) as key (%s)...",
			$ns,
			$src_id,
			$dst_profile->extension_id,
			$dst_key
		));
		
		// Free resources
		if($is_small) {
			unset($data);
		} else {
			@unlink(DevblocksPlatform::getTempFileInfo($fp_in));
			if(is_resource($fp_in))
				fclose($fp_in);
		}
		
		$src_engine->delete($ns, $src_key);
		$logger->info(sprintf("[Storage] Deleted %s %d from source (%s)...",
			$ns,
			$src_id,
			$src_profile->extension_id
		));
		
		$logger->info(''); // blank
	}
};

class View_Attachment extends C4_AbstractView implements IAbstractView_Subtotals, IAbstractView_QuickSearch {
	const DEFAULT_ID = 'attachment';

	function __construct() {
		$translate = DevblocksPlatform::getTranslationService();
	
		$this->id = self::DEFAULT_ID;
		$this->name = mb_ucfirst($translate->_('common.attachment'));
		$this->renderLimit = 25;
		$this->renderSortBy = SearchFields_Attachment::UPDATED;
		$this->renderSortAsc = false;

		$this->view_columns = array(
			SearchFields_Attachment::MIME_TYPE,
			SearchFields_Attachment::STORAGE_SIZE,
			SearchFields_Attachment::STORAGE_EXTENSION,
			SearchFields_Attachment::STORAGE_KEY,
			SearchFields_Attachment::UPDATED,
		);

		$this->addColumnsHidden(array(
			SearchFields_Attachment::VIRTUAL_BUNDLE_SEARCH,
			SearchFields_Attachment::VIRTUAL_CONTEXT_LINK,
			SearchFields_Attachment::VIRTUAL_HAS_FIELDSET,
			SearchFields_Attachment::VIRTUAL_ON,
		));
		
		$this->doResetCriteria();
	}
	
	/**
	 * @return array|false
	 * @throws Exception_DevblocksDatabaseQueryTimeout
	 */
	protected function _getData() {
		return DAO_Attachment::search(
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
		
		$this->_lazyLoadCustomFieldsIntoObjects($objects, 'SearchFields_Attachment');
		
		return $objects;
	}
	
	function getDataAsObjects($ids=null, &$total=null) {
		return $this->_getDataAsObjects('DAO_Attachment', $ids, $total);
	}
	
	function getDataSample($size) {
		return $this->_doGetDataSample('DAO_Attachment', $size);
	}

	function getSubtotalFields() {
		$all_fields = $this->getParamsAvailable(true);
		
		$fields = array();

		if(is_array($all_fields))
		foreach($all_fields as $field_key => $field_model) {
			$pass = false;
			
			switch($field_key) {
				// Fields
				case SearchFields_Attachment::NAME:
				case SearchFields_Attachment::MIME_TYPE:
				case SearchFields_Attachment::STORAGE_EXTENSION:
					$pass = true;
					break;
					
				// Virtuals
				case SearchFields_Attachment::VIRTUAL_CONTEXT_LINK:
				case SearchFields_Attachment::VIRTUAL_HAS_FIELDSET:
					$pass = true;
					break;
					
				// Valid custom fields
				default:
					if(DevblocksPlatform::strStartsWith($field_key, 'cf_'))
						$pass = $this->_canSubtotalCustomField($field_key);
					break;
			}
			
			if($pass)
				$fields[$field_key] = $field_model;
		}
		
		return $fields;
	}
	
	function getSubtotalCounts($column) {
		$counts = array();
		$fields = $this->getFields();
		$context = CerberusContexts::CONTEXT_ATTACHMENT;

		if(!isset($fields[$column]))
			return array();
		
		switch($column) {
			case SearchFields_Attachment::NAME:
			case SearchFields_Attachment::MIME_TYPE:
				$counts = $this->_getSubtotalCountForStringColumn($context, $column);
				break;
				
			case SearchFields_Attachment::STORAGE_EXTENSION:
				$extensions = Extension_DevblocksStorageEngine::getAll(false);
				$label_map = array_column(DevblocksPlatform::objectsToArrays($extensions), 'name', 'id');
				$counts = $this->_getSubtotalCountForStringColumn($context, $column, $label_map);
				break;
				
			case SearchFields_Attachment::VIRTUAL_CONTEXT_LINK:
				$counts = $this->_getSubtotalCountForContextLinkColumn($context, $column);
				break;
				
			case SearchFields_Attachment::VIRTUAL_HAS_FIELDSET:
				$counts = $this->_getSubtotalCountForHasFieldsetColumn($context, $column);
				break;
				
			default:
				// Custom fields
				if(DevblocksPlatform::strStartsWith($column, 'cf_')) {
					$counts = $this->_getSubtotalCountForCustomColumn($context, $column);
				}
				
				break;
		}
		
		return $counts;
	}
	
	function getQuickSearchFields() {
		$search_fields = SearchFields_Attachment::getFields();
	
		$fields = array(
			'text' => 
				array(
					'type' => DevblocksSearchCriteria::TYPE_TEXT,
					'options' => array('param_key' => SearchFields_Attachment::NAME, 'match' => DevblocksSearchCriteria::OPTION_TEXT_PREFIX),
				),
			'bundle' => 
				array(
					'type' => DevblocksSearchCriteria::TYPE_VIRTUAL,
					'options' => array('param_key' => SearchFields_Attachment::VIRTUAL_BUNDLE_SEARCH),
					'examples' => [
						['type' => 'search', 'context' => CerberusContexts::CONTEXT_FILE_BUNDLE, 'q' => ''],
					]
				),
			'fieldset' =>
				array(
					'type' => DevblocksSearchCriteria::TYPE_VIRTUAL,
					'options' => array('param_key' => SearchFields_Attachment::VIRTUAL_HAS_FIELDSET),
					'examples' => [
						['type' => 'search', 'context' => CerberusContexts::CONTEXT_CUSTOM_FIELDSET, 'qr' => 'context:' . CerberusContexts::CONTEXT_ATTACHMENT],
					]
				),
			'id' => 
				array(
					'type' => DevblocksSearchCriteria::TYPE_NUMBER,
					'options' => array('param_key' => SearchFields_Attachment::ID),
					'examples' => [
						['type' => 'chooser', 'context' => CerberusContexts::CONTEXT_ATTACHMENT, 'q' => ''],
					]
				),
			'mimetype' => 
				array(
					'type' => DevblocksSearchCriteria::TYPE_TEXT,
					'options' => array('param_key' => SearchFields_Attachment::MIME_TYPE),
					'suggester' => [
						'type' => 'autocomplete',
						'query' => 'type:worklist.subtotals of:attachment by:mimetype~25 query:(mimetype:{{term}}*) format:dictionaries',
						'key' => 'mimetype',
						'limit' => 25,
					],
				),
			'name' => 
				array(
					'type' => DevblocksSearchCriteria::TYPE_TEXT,
					'options' => array('param_key' => SearchFields_Attachment::NAME),
				),
			'size' => 
				array(
					'type' => DevblocksSearchCriteria::TYPE_VIRTUAL,
					'options' => array('param_key' => SearchFields_Attachment::STORAGE_SIZE),
					'examples' => [
						'>1MB',
						'<=512KB',
					]
				),
			'storage.extension' => 
				array(
					'type' => DevblocksSearchCriteria::TYPE_TEXT,
					'options' => array('param_key' => SearchFields_Attachment::STORAGE_EXTENSION),
				),
			'updated' => 
				array(
					'type' => DevblocksSearchCriteria::TYPE_DATE,
					'options' => array('param_key' => SearchFields_Attachment::UPDATED),
				),
		);
		
		// Add quick search links
		
		$fields = self::_appendVirtualFiltersFromQuickSearchContexts('links', $fields, 'links', SearchFields_Attachment::VIRTUAL_CONTEXT_LINK);
		
		// on.*
		
		$fields = self::_appendVirtualFiltersFromQuickSearchContexts('on', $fields, 'search', SearchFields_Attachment::VIRTUAL_ON);
		
		// Add searchable custom fields
		
		$fields = self::_appendFieldsFromQuickSearchContext(CerberusContexts::CONTEXT_ATTACHMENT, $fields, null);
		
		// Add is_sortable
		
		$fields = self::_setSortableQuickSearchFields($fields, $search_fields);
		
		// Sort by keys
		ksort($fields);
		
		return $fields;
	}	
	
	function getParamFromQuickSearchFieldTokens($field, $tokens) {
		switch($field) {
			case 'bundle':
				return DevblocksSearchCriteria::getVirtualQuickSearchParamFromTokens($field, $tokens, SearchFields_Attachment::VIRTUAL_BUNDLE_SEARCH);
				
			case 'fieldset':
				return DevblocksSearchCriteria::getVirtualQuickSearchParamFromTokens($field, $tokens, '*_has_fieldset');
				
			case 'size':
				return DevblocksSearchCriteria::getBytesParamFromTokens(SearchFields_Attachment::STORAGE_SIZE, $tokens);
				
			default:
				if($field == 'links' || substr($field, 0, 6) == 'links.')
					return DevblocksSearchCriteria::getContextLinksParamFromTokens($field, $tokens);
				
				if($field == 'on' || DevblocksPlatform::strStartsWith($field, 'on.'))
					return DevblocksSearchCriteria::getVirtualContextParamFromTokens($field, $tokens, 'on', SearchFields_Attachment::VIRTUAL_ON);
				
				$search_fields = $this->getQuickSearchFields();
				return DevblocksSearchCriteria::getParamFromQueryFieldTokens($field, $tokens, $search_fields);
		}
	}
	
	function render() {
		$this->_sanitize();
		
		$tpl = DevblocksPlatform::services()->template();
		$tpl->assign('id', $this->id);
		$tpl->assign('view', $this);

		// Custom fields
		$custom_fields = DAO_CustomField::getByContext(CerberusContexts::CONTEXT_ATTACHMENT);
		$tpl->assign('custom_fields', $custom_fields);

		$tpl->assign('view_template', 'devblocks:cerberusweb.core::internal/attachments/view.tpl');
		$tpl->display('devblocks:cerberusweb.core::internal/views/subtotals_and_view.tpl');
	}

	function renderCriteriaParam($param) {
		$field = $param->field;
		$values = !is_array($param->value) ? array($param->value) : $param->value;

		switch($field) {
			case SearchFields_Attachment::STORAGE_EXTENSION:
				$label_map = SearchFields_Attachment::getLabelsForKeyValues($field, $values);
				parent::_renderCriteriaParamString($param, $label_map);
				break;
				
			default:
				parent::renderCriteriaParam($param);
				break;
		}
	}

	function renderVirtualCriteria($param) {
		$key = $param->field;
		
		switch($key) {
			case SearchFields_Attachment::VIRTUAL_BUNDLE_SEARCH:
				echo sprintf("%s matches <b>%s</b>",
					DevblocksPlatform::strEscapeHtml(DevblocksPlatform::translateCapitalized('common.file_bundle')),
					DevblocksPlatform::strEscapeHtml($param->value)
				);
				break;
				
			case SearchFields_Attachment::VIRTUAL_CONTEXT_LINK:
				$this->_renderVirtualContextLinks($param);
				break;
				
			case SearchFields_Attachment::VIRTUAL_HAS_FIELDSET:
				$this->_renderVirtualHasFieldset($param);
				break;
				
			case SearchFields_Attachment::VIRTUAL_ON:
				$this->_renderVirtualContextLinks($param, 'On', 'On', 'On', 'attachment links');
				break;
		}
	}

	function getFields() {
		return SearchFields_Attachment::getFields();
	}

	function doSetCriteria($field, $oper, $value) {
		$criteria = null;

		switch($field) {
			case SearchFields_Attachment::NAME:
			case SearchFields_Attachment::MIME_TYPE:
			case SearchFields_Attachment::STORAGE_KEY:
			case SearchFields_Attachment::STORAGE_EXTENSION:
			case SearchFields_Attachment::STORAGE_SHA1HASH:
				$criteria = $this->_doSetCriteriaString($field, $oper, $value);
				break;
				
			case SearchFields_Attachment::ID:
			case SearchFields_Attachment::STORAGE_PROFILE_ID:
			case SearchFields_Attachment::STORAGE_SIZE:
				$criteria = new DevblocksSearchCriteria($field,$oper,$value);
				break;
				
			case SearchFields_Attachment::UPDATED:
				$criteria = $this->_doSetCriteriaDate($field, $oper);
				break;
				
			case SearchFields_Attachment::VIRTUAL_CONTEXT_LINK:
				$context_links = DevblocksPlatform::importGPC($_POST['context_link'] ?? null, 'array', []);
				$criteria = new DevblocksSearchCriteria($field,DevblocksSearchCriteria::OPER_IN,$context_links);
				break;
				
			case SearchFields_Attachment::VIRTUAL_HAS_FIELDSET:
				$options = DevblocksPlatform::importGPC($_POST['options'] ?? null, 'array', []);
				$criteria = new DevblocksSearchCriteria($field,DevblocksSearchCriteria::OPER_IN,$options);
				break;
				
			default:
				// Custom Fields
				if(substr($field,0,3)=='cf_') {
					$criteria = $this->_doSetCriteriaCustomField($field, substr($field,3));
				}
				break;
		}

		if(!empty($criteria)) {
			$this->addParam($criteria, $field);
			$this->renderPage = 0;
		}
	}
};

class Context_Attachment extends Extension_DevblocksContext implements IDevblocksContextPeek, IDevblocksContextProfile {
	const ID = CerberusContexts::CONTEXT_ATTACHMENT;
	const URI = 'attachment';
	
	static function isReadableByActor($models, $actor) {
		// Everyone can view attachment meta
		return CerberusContexts::allowEverything($models);
	}
	
	static function isWriteableByActor($models, $actor) {
		return self::_isWriteableOnlyByAdmin($models, $actor);
	}
	
	static function isDeletableByActor($models, $actor) {
		return self::isWriteableByActor($models, $actor);
	}
	
	/**
	 * Reduce caller-supplied attachment IDs to those the actor can download, so
	 * linking them to a new record can't grant access to unrelated files.
	 */
	static function filterDownloadableByActor($file_ids, $actor) : array {
		if(!is_array($file_ids))
			$file_ids = [$file_ids];
		
		if(!($file_ids = array_unique(array_filter(DevblocksPlatform::sanitizeArray($file_ids, 'int')))))
			return [];
		
		if(!is_array($privs = self::isDownloadableByActor($file_ids, $actor)))
			return [];
		
		return array_values(array_intersect($file_ids, array_keys(array_filter($privs))));
	}
	
	static function isDownloadableByActor($models, $actor) {
		if(!($actor = CerberusContexts::polymorphActorToDictionary($actor)))
			return CerberusContexts::denyEverything($models);
		
		if(CerberusContexts::isActorAnAdmin($actor)) {
			return CerberusContexts::allowEverything($models);
		}
		
		if(!($dicts = CerberusContexts::polymorphModelsToDictionaries($models, CerberusContexts::CONTEXT_ATTACHMENT)))
			return CerberusContexts::denyEverything($models);
		
		$results = array_fill_keys(array_keys($dicts), false);
		
		$db = DevblocksPlatform::services()->database();
		
		// Approve attachments by session (worklist export)

		$view_export_file_id = $_SESSION['view_export_file_id'] ?? null;
		
		if(isset($results[$view_export_file_id]))
			$results[$view_export_file_id] = true;
		
		// Approve attachments by message links
		
		if(!($worker = DAO_Worker::get($actor->id)))
			return CerberusContexts::denyEverything($models);
		
		$memberships = $worker->getMemberships();
		
		$sql_approve_by_messages = sprintf("select distinct attachment_id ".
			"from attachment_link ".
			"where attachment_id in (%s) ".
			"and context = 'cerberusweb.contexts.message' ".
			"and context_id in ".
			"(".
			"select message.id from message inner join ticket on (message.ticket_id=ticket.id) ".
			"where message.id in (context_id) ".
			"and ticket.group_id in (select id from worker_group where is_private = 0 or id in (%s)) ".
			")",
			implode(',', DevblocksPlatform::sanitizeArray(array_keys($dicts), 'int')),
			implode(',', DevblocksPlatform::sanitizeArray(array_keys($memberships), 'int'))
		);
		$approved_files = $db->GetArrayReader($sql_approve_by_messages);
		
		foreach($approved_files as $approved_file) {
			$results[$approved_file['attachment_id']] = true;
		}
		
		// Determine which context_ids still aren't approved yet.
		
		$remaining = array_filter($results, function($bool) {
			return !$bool;
		});
		
		// Loop through dictionaries
		
		foreach(array_keys($remaining) as $context_id) {
			$dict = $dicts[$context_id];
			
			// If pre-approved, skip.
			if($results[$context_id])
				continue;
				
			if(!($links = DAO_Attachment::getLinks($dict->id)) || empty($links))
				continue;
			
			foreach($links as $context => $ids) {
				if(self::_isAnyLinkedRecordReadableByActor($dict->id, $context, $ids, $actor)) {
					$results[$context_id] = true;
					continue 2;
				}
			}
		}
		
		if(is_array($models)) {
			return $results;
		} else {
			return array_shift($results);
		}
	}
	
	/**
	 * Whether the actor can read any of the given records an attachment is linked to.
	 *
	 * Comments, drafts, workers, and custom fields are readable by everyone, so a link to one
	 * of those can't authorize a download by itself. Those are resolved to the record that
	 * actually owns the content instead (a comment's target, a draft's author or ticket,
	 * the uploader, or the records whose file field holds this attachment).
	 */
	private static function _isAnyLinkedRecordReadableByActor(int $file_id, string $context, array $ids, DevblocksDictionaryDelegate $actor, int $depth=0) : bool {
		if(!($ids = DevblocksPlatform::sanitizeArray($ids, 'int')))
			return false;
		
		// Comments on comments (etc.) shouldn't recurse forever
		if($depth > 5)
			return false;
		
		switch($context) {
			case CerberusContexts::CONTEXT_WORKER:
				// Only the worker who uploaded a file (it's linked to them)
				return $actor->_context == CerberusContexts::CONTEXT_WORKER && in_array(intval($actor->id), $ids);
			
			case CerberusContexts::CONTEXT_COMMENT:
				// Readable if the comment's target record is readable
				foreach(DAO_Comment::getIds($ids) as $comment) {
					if(self::_isAnyLinkedRecordReadableByActor($file_id, $comment->context, [$comment->context_id], $actor, $depth + 1))
						return true;
				}
				return false;
			
			case CerberusContexts::CONTEXT_DRAFT:
				// Readable by the draft's author, or by anyone who can read its ticket
				foreach(DAO_MailQueue::getIds($ids) as $draft) {
					if($actor->_context == CerberusContexts::CONTEXT_WORKER && $draft->worker_id == $actor->id)
						return true;
					
					if($draft->ticket_id && self::_isAnyLinkedRecordReadableByActor($file_id, CerberusContexts::CONTEXT_TICKET, [$draft->ticket_id], $actor, $depth + 1))
						return true;
				}
				return false;
				
			case CerberusContexts::CONTEXT_CUSTOM_FIELD:
				// Readable if any record with this file in one of these fields is readable
				$db = DevblocksPlatform::services()->database();
				
				$rows = $db->GetArrayReader(sprintf("SELECT context, context_id FROM custom_field_numbervalue WHERE field_id IN (%s) AND field_value = %d LIMIT 500",
					implode(',', $ids),
					$file_id
				));
				
				$records = [];
				
				foreach($rows as $row)
					$records[$row['context']][] = intval($row['context_id']);
				
				foreach($records as $record_context => $record_ids) {
					if(self::_isAnyLinkedRecordReadableByActor($file_id, $record_context, $record_ids, $actor, $depth + 1))
						return true;
				}
				return false;
		}
		
		if(!($mft = Extension_DevblocksContext::get($context, false)))
			return false;
		
		$class = $mft->class;
		
		if(!class_exists($class))
			return false;
		
		if(!is_array($privs = $class::isReadableByActor($ids, $actor)))
			return false;
		
		return false !== array_search(true, $privs);
	}
	
	function profileGetUrl($context_id) {
		if(empty($context_id))
			return '';
	
		$url_writer = DevblocksPlatform::services()->url();
		$url = $url_writer->writeNoProxy('c=profiles&type=attachment&id='.$context_id, true);
		return $url;
	}
	
	function profileGetFields($model=null) {
		$translate = DevblocksPlatform::getTranslationService();
		$properties = [];
		
		if(is_null($model))
			$model = new Model_Attachment();
		
		$properties['name'] = array(
			'label' => mb_ucfirst($translate->_('common.name')),
			'type' => Model_CustomField::TYPE_LINK,
			'value' => $model->id,
			'params' => [
				'context' => CerberusContexts::CONTEXT_ATTACHMENT,
			],
		);
		
		$properties['id'] = array(
			'label' => DevblocksPlatform::translate('common.id'),
			'type' => Model_CustomField::TYPE_NUMBER,
			'value' => $model->id,
		);
		
		$properties['mime_type'] = array(
			'label' => mb_ucfirst($translate->_('attachment.mime_type')),
			'type' => Model_CustomField::TYPE_SINGLE_LINE,
			'value' => $model->mime_type,
		);
		
		$properties['storage_size'] = array(
			'label' => mb_ucfirst($translate->_('common.size')),
			'type' => Model_CustomField::TYPE_SINGLE_LINE,
			'value' => DevblocksPlatform::strPrettyBytes($model->storage_size),
		);
		
		$properties['storage_extension'] = array(
			'label' => mb_ucfirst($translate->_('common.storage_extension')),
			'type' => Model_CustomField::TYPE_SINGLE_LINE,
			'value' => $model->storage_extension,
		);
		
		$properties['storage_key'] = array(
			'label' => mb_ucfirst($translate->_('common.storage_key')),
			'type' => Model_CustomField::TYPE_SINGLE_LINE,
			'value' => $model->storage_key,
		);
			
		$properties['updated'] = array(
			'label' => DevblocksPlatform::translateCapitalized('common.updated'),
			'type' => Model_CustomField::TYPE_DATE,
			'value' => $model->updated,
		);
		
		return $properties;
	}
	
	function getMeta($context_id) {
		if(null == ($attachment = DAO_Attachment::get($context_id)))
			return [];

		return array(
			'id' => $attachment->id,
			'name' => $attachment->name,
			'permalink' => null,
			'updated' => $attachment->updated,
		);
	}
	
	function getRandom() {
		return DAO_Attachment::random();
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
	
	function getDefaultProperties() {
		return array(
			'mime_type',
			'size',
			'storage_extension',
			'storage_key',
			'updated',
		);
	}
	
	function getContext($attachment, &$token_labels, &$token_values, $prefix=null) {
		$fields = DAO_CustomField::getByContext(CerberusContexts::CONTEXT_ATTACHMENT);

		$url_writer = DevblocksPlatform::services()->url();
		$translate = DevblocksPlatform::getTranslationService();
		
		if(is_null($prefix))
			$prefix = 'Attachment:';
		
		// Polymorph
		if(is_numeric($attachment)) {
			$attachment = DAO_Attachment::get($attachment);
		} elseif($attachment instanceof Model_Attachment) {
			// It's what we want already.
		} elseif(is_array($attachment)) {
			$attachment = Cerb_ORMHelper::recastArrayToModel($attachment, 'Model_Attachment');
		} elseif(strlen(strval($attachment)) == 40) { // SHA-1 HASH
			$attachment = DAO_Attachment::get(intval(DAO_Attachment::getBySha1Hash($attachment)));
		} else {
			$attachment = null;
		}
			
		// Token labels
		$token_labels = array(
			'_label' => $prefix,
			'id' => $prefix.$translate->_('common.id'),
			'mime_type' => $prefix.$translate->_('attachment.mime_type'),
			'name' => $prefix.$translate->_('common.name'),
			'size' => $prefix.$translate->_('common.size'),
			'storage_extension' => $prefix.$translate->_('common.storage_extension'),
			'storage_key' => $prefix.$translate->_('common.storage_key'),
			'storage_sha1hash' => $prefix.$translate->_('attachment.storage_sha1hash'),
			'updated' => $prefix.$translate->_('common.updated'),
			'url_download' => $prefix.$translate->_('common.url'),
		);
		
		// Token types
		$token_types = array(
			'id' => 'id',
			'mime_type' => Model_CustomField::TYPE_SINGLE_LINE,
			'name' => Model_CustomField::TYPE_SINGLE_LINE,
			'size' => 'size_bytes',
			'storage_extension' => Model_CustomField::TYPE_SINGLE_LINE,
			'storage_key' => Model_CustomField::TYPE_SINGLE_LINE,
			'storage_sha1hash' => Model_CustomField::TYPE_SINGLE_LINE,
			'updated' => Model_CustomField::TYPE_DATE,
			'url_download' => Model_CustomField::TYPE_URL,
		);
		
		// Custom field/fieldset token labels
		if(false !== ($custom_field_labels = $this->_getTokenLabelsFromCustomFields($fields, $prefix)) && is_array($custom_field_labels))
			$token_labels = array_merge($token_labels, $custom_field_labels);
		
		// Custom field/fieldset token types
		if(false !== ($custom_field_types = $this->_getTokenTypesFromCustomFields($fields, $prefix)) && is_array($custom_field_types))
			$token_types = array_merge($token_types, $custom_field_types);
		
		// Token values
		$token_values = [];
		
		$token_values['_context'] = Context_Attachment::ID;
		$token_values['_type'] = Context_Attachment::URI;
		
		$token_values['_types'] = $token_types;
		
		if(null != $attachment) {
			$token_values['_loaded'] = true;
			$token_values['_label'] = $attachment->name;
			
			$token_values['id'] = $attachment->id;
			$token_values['mime_type'] = $attachment->mime_type;
			$token_values['name'] = $attachment->name;
			$token_values['size'] = $attachment->storage_size;
			$token_values['storage_extension'] = $attachment->storage_extension;
			$token_values['storage_key'] = $attachment->storage_key;
			$token_values['storage_sha1hash'] = $attachment->storage_sha1hash;
			$token_values['updated'] = $attachment->updated;
			
			$token_values['url_download'] = $url_writer->write(
				sprintf('c=files&id=%d&name=%s',
					$attachment->id,
					urlencode($attachment->name)
				),
				true
			);
			
			// Custom fields
			$token_values = $this->_importModelCustomFieldsAsValues($attachment, $token_values);
			
			// URL
			$url_writer = DevblocksPlatform::services()->url();
			$token_values['record_url'] = $url_writer->writeNoProxy(sprintf("c=profiles&type=attachment&id=%d-%s",$attachment->id, DevblocksPlatform::strToPermalink($attachment->name)), true);
		}
		
		return true;
	}

	function getKeyToDaoFieldMap() {
		return [
			'attach' => '_attach',
			'content' => '_content',
			'id' => DAO_Attachment::ID,
			'links' => '_links',
			'mime_type' => DAO_Attachment::MIME_TYPE,
			'name' => DAO_Attachment::NAME,
			'size' => DAO_Attachment::STORAGE_SIZE,
			'storage_extension' => DAO_Attachment::STORAGE_EXTENSION,
			'storage_key' => DAO_Attachment::STORAGE_KEY,
			'updated' => DAO_Attachment::UPDATED,
		];
	}
	
	function getKeyMeta($with_dao_fields=true) {
		$keys = parent::getKeyMeta($with_dao_fields);
		
		$keys['attach']['type'] = 'links';
		$keys['attach']['notes'] = 'An array of `type:id` tuples to attach this file to';
		$keys['content']['notes'] = 'The optional content of this file. For binary, base64-encode in [data URI format](https://en.wikipedia.org/wiki/Data_URI_scheme). For `application/vnd.cerb.uri` this should be a URI like `cerb:automation_resource:3ed620aa-a4b5-11ec-89ea-6b1bb00ef554`';
		$keys['mime_type']['notes'] = 'The MIME type of this file (e.g. `image/png`); defaults to `application/octet-stream`. Can be `application/vnd.cerb.uri` for an [automation resource](/docs/records/types/automation_resource/) URI in `content`.';
		$keys['name']['notes'] = 'The filename';
		
		$keys['url_download'] = [
			'key' => 'url_download',
			'is_immutable' => true,
			'is_required' => false,
			'notes' => 'The download URL for the attachment',
			'type' => 'string',
		];
		
		return $keys;
	}
	
	function getKeyAutocompleteSuggestions() : array {
		return [
			'mime_type' => [
				'application/octet-stream',
				'application/json',
				'image/png',
				'text/plain',
				'text/html',
			],
		];
	}
	
	function getDaoFieldsFromKeyAndValue($key, $value, &$out_fields, $data, &$error) {
		switch(DevblocksPlatform::strLower($key)) {
			case 'attach':
				$this->_getDaoFieldsAttach($value, $out_fields, $error);
				break;
			
			case 'content':
				$out_fields['_content'] = $value;
				break;
		}
		
		return true;
	}
	
	protected function _getDaoFieldsAttach($value, &$out_fields, &$error) {
		if(!is_array($value)) {
			$error = 'must be an array of context:id pairs.';
			return false;
		}
		
		$links = [];
		
		foreach($value as &$tuple) {
			$is_unlink = false;
			
			if(DevblocksPlatform::strStartsWith($tuple, ['-'])) {
				$is_unlink = true;
				$tuple = ltrim($tuple, '-');
			}
			
			list($context, $id) = array_pad(explode(':', $tuple, 2), 2, null);
			
			if(false == ($context_ext = Extension_DevblocksContext::getByAlias($context, false))) {
				$error = sprintf("has a link with an invalid context (%s)", $tuple);
				return false;
			}
			
			$context = $context_ext->id;
			
			$tuple = sprintf("%s%s:%d",
				$is_unlink ? '-' : '',
				$context,
				$id
			);
			
			$links[] = $tuple;
		}
		
		if(false == ($json = json_encode($links))) {
			$error = 'could not be JSON encoded.';
			return false;
		}
		
		$out_fields['_attach'] = $json;
	}
	
	function lazyLoadGetKeys() {
		$lazy_keys = parent::lazyLoadGetKeys();
		
		$lazy_keys['on'] = [
			'label' => '[Records](/docs/records/) attached to (max 100)',
			'type' => 'records',
		];
		
		$lazy_keys['on.<type>'] = [
			'label' => '[Records](/docs/records/) attached to by [record type](/docs/records/types/)',
			'type' => 'records',
		];
		
		return $lazy_keys;
	}
	
	function lazyLoadContextValues($token, $dictionary) {
		if(!isset($dictionary['id']))
			return;

		$context = CerberusContexts::CONTEXT_ATTACHMENT;
		$context_id = $dictionary['id'];
		
		$is_loaded = $dictionary['_loaded'] ?? false;
		$values = array();
		
		if(!$is_loaded) {
			$labels = array();
			CerberusContexts::getContext($context, $context_id, $labels, $values, null, true, true);
		}
		
		switch($token) {
			default:
				if($token === 'on' || DevblocksPlatform::strStartsWith($token, ['on.', 'on:'])) {
					list($record_identifier, $record_expands) = array_pad(explode(':', $token), 2, null);
					
					if(!($record_alias = DevblocksPlatform::services()->string()->strAfter($record_identifier, '.'))) {
						if(($links = $this->_lazyLoadAttach($context_id, $record_expands)) && is_array($links))
							$values = array_merge($values, $links);
						
					} else {
						if(($on_context = Extension_DevblocksContext::getByAlias($record_alias))) {
							if(($links = $this->_lazyLoadAttach($context_id, [$on_context->id => $record_expands]))) {
								if(!array_key_exists('on', $values))
									$values['on'] = [];
								
								$values['on'] = array_merge($values['on'], $links['on']);
							}
						}
					}
					
				} else {
					$defaults = $this->_lazyLoadDefaults($token, $dictionary);
					$values = array_merge($values, $defaults);
				}
				break;
		}
		
		return $values;
	}
	
	private function _lazyLoadAttach($context_id, $context_expands=null) {
		if(!$context_expands || is_string($context_expands)) {
			$results = DAO_Attachment::getLinks($context_id, null, 100);
			$context_expands = ['*' => $context_expands ?: ''];
		} else {
			$results = DAO_Attachment::getLinks($context_id, array_keys($context_expands), 100);
		}
		
		$token_values = [
			'on' => [],
		];
		
		foreach($results as $result_context => $result_ids) {
			$result_context_records = [];
			
			foreach($result_ids as $result_id) {
				$result_context_records[] = DevblocksDictionaryDelegate::instance([
					'_context' => $result_context,
					'id' => $result_id,
				]);
			}
			
			$record_expands = ($context_expands[$result_context] ?? null) ?: $context_expands['*'] ?? null;
			
			if($record_expands) {
				foreach(DevblocksPlatform::parseCsvString($record_expands) as $expand_key) {
					DevblocksDictionaryDelegate::bulkLazyLoad($result_context_records, $expand_key);
				}
			}
			
			$token_values['on'] = array_merge($token_values['on'], $result_context_records);
		}
		
		return $token_values;
	}
	
	function getChooserView($view_id=null) {
		if(empty($view_id))
			$view_id = 'chooser_'.str_replace('.','_',$this->id).time().mt_rand(0,9999);
		
		if(false == $this->getViewClass())
			return;
		
		// View
		$defaults = C4_AbstractViewModel::loadFromClass($this->getViewClass());
		$defaults->id = $view_id;
		$defaults->is_ephemeral = true;
		
		$view = C4_AbstractViewLoader::getView($view_id, $defaults);
		$view->name = DevblocksPlatform::translate('common.attachments', DevblocksPlatform::TRANSLATE_CAPITALIZE);
		$view->addParams(array(), true);
		$view->renderSortBy = SearchFields_Attachment::UPDATED;
		$view->renderSortAsc = false;
		$view->renderLimit = 10;
		$view->renderTemplate = 'contextlinks_chooser';
		return $view;
	}
	
	function getView($context=null, $context_id=null, $options=array(), $view_id=null) {
		$view_id = !empty($view_id) ? $view_id : str_replace('.','_',$this->id);
		
		if(false == $this->getViewClass())
			return;
		
		$defaults = C4_AbstractViewModel::loadFromClass($this->getViewClass());
		$defaults->id = $view_id;

		$view = C4_AbstractViewLoader::getView($view_id, $defaults);
		$view->name = DevblocksPlatform::translate('common.attachments', DevblocksPlatform::TRANSLATE_CAPITALIZE);
		
		$params_req = array();
		
		if(!empty($context) && !empty($context_id)) {
			$params_req = array(
				new DevblocksSearchCriteria(SearchFields_Attachment::VIRTUAL_CONTEXT_LINK,'in',array($context.':'.$context_id)),
			);
		}
		
		$view->addParamsRequired($params_req, true);
		
		$view->renderTemplate = 'context';
		return $view;
	}
	
	function renderPeekPopup($context_id=0, $view_id='', $edit=false) {
		$tpl = DevblocksPlatform::services()->template();
		$active_worker = CerberusApplication::getActiveWorker();
		$context = CerberusContexts::CONTEXT_ATTACHMENT;
		
		$tpl->assign('view_id', $view_id);
		
		$model = null;
		
		if($context_id) {
			if(false == ($model = DAO_Attachment::get($context_id)))
				DevblocksPlatform::dieWithHttpError(null, 404);
		}
		
		if(!$context_id || $edit) {
			if($model) {
				if(!Context_Attachment::isWriteableByActor($model, $active_worker))
					DevblocksPlatform::dieWithHttpError(null, 403);
				
				$tpl->assign('model', $model);
			}
			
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
			$tpl->display('devblocks:cerberusweb.core::internal/attachments/peek_edit.tpl');
			
		} else {
			Page_Profiles::renderCard($context, $context_id, $model);
		}
	}
	
};
