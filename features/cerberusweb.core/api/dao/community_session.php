<?php
class DAO_CommunitySession extends Cerb_ORMHelper {
	const CREATED = 'created';
	const CSRF_TOKEN = 'csrf_token';
	const PORTAL_ID = 'portal_id';
	const PROPERTIES = 'properties';
	const SESSION_ID = 'session_id';
	const UPDATED = 'updated';
	
	private function __construct() {}
	
	static function getFields() {
		$validation = DevblocksPlatform::services()->validation();
		
		$validation
			->addField(self::CREATED)
			->timestamp()
			;
		$validation
			->addField(self::CSRF_TOKEN)
			->string()
			;
		$validation
			->addField(self::PORTAL_ID)
			->id()
			->addValidator($validation->validators()->contextId(CerberusContexts::CONTEXT_PORTAL))
			->setRequired(true)
			;
		$validation
			->addField(self::PROPERTIES)
			->string()
			->setMaxLength(65535)
			;
		$validation
			->addField(self::SESSION_ID)
			->string()
			->setMaxLength(64)
			->setRequired(true)
			;
		$validation
			->addField(self::UPDATED)
			->timestamp()
			;
		
		return $validation->getFields();
	}
	
	static public function save(Model_CommunitySession $session) {
		$db = DevblocksPlatform::services()->database();
		
		$sql = sprintf("UPDATE community_session SET updated = %d, properties = %s WHERE session_id = %s AND portal_id = %d",
			time(),
			$db->qstr(json_encode($session->getProperties())),
			$db->qstr($session->session_id),
			$session->portal_id
		);
		$db->ExecuteMaster($sql);
	}
	
	/**
	 * @param string $session_id
	 * @param integer $portal_id
	 * @return Model_CommunitySession
	 */
	static public function get($session_id, $portal_id) {
		$db = DevblocksPlatform::services()->database();
		
		$sql = sprintf("SELECT session_id, portal_id, created, updated, csrf_token, properties ".
			"FROM community_session ".
			"WHERE session_id = %s ".
			"AND portal_id = %d ",
			$db->qstr($session_id),
			$portal_id
		);
		$row = $db->GetRowReader($sql);
		
		if(empty($row)) {
			$session = self::create($session_id, $portal_id);
			
		} else {
			$session = new Model_CommunitySession();
			$session->session_id = $row['session_id'];
			$session->portal_id = intval($row['portal_id']);
			$session->created = intval($row['created']);
			$session->updated = intval($row['updated']);
			$session->csrf_token = $row['csrf_token'];
			$session->nonce = sha1($session->csrf_token);
			
			if(!empty($row['properties']))
				try {
					$session->setProperties(json_decode($row['properties'], true) ?: []);
				} catch (Throwable) {
					$session->setProperties([]);
				}
		}
		
		return $session;
	}
	
	static public function exists(string $session_id, int $portal_id) : bool {
		$db = DevblocksPlatform::services()->database();
		
		$sql = sprintf("SELECT 1 FROM community_session WHERE session_id = %s AND portal_id = %d",
			$db->qstr($session_id),
			$portal_id
		);
		
		return (bool) $db->GetOneMaster($sql);
	}
	
	/**
	 * Move a session row to a new ID and CSRF token, keeping its properties.
	 */
	static public function rotate(string $old_session_id, string $new_session_id, int $portal_id, string $csrf_token) : bool {
		$db = DevblocksPlatform::services()->database();
		
		$sql = sprintf("UPDATE community_session SET session_id = %s, csrf_token = %s, updated = %d WHERE session_id = %s AND portal_id = %d",
			$db->qstr($new_session_id),
			$db->qstr($csrf_token),
			time(),
			$db->qstr($old_session_id),
			$portal_id
		);
		
		if(false === $db->ExecuteMaster($sql))
			return false;
		
		return 1 == $db->Affected_Rows();
	}
	
	static public function delete($session_id, $portal_id) {
		$db = DevblocksPlatform::services()->database();
		
		$sql = sprintf("DELETE FROM community_session WHERE session_id = %s AND portal_id = %d",
			$db->qstr($session_id),
			$portal_id
		);
		$db->ExecuteMaster($sql);
		
		return TRUE;
	}
	
	static public function deleteByPortalId($portal_id) {
		$db = DevblocksPlatform::services()->database();
		
		$sql = sprintf("DELETE FROM community_session WHERE portal_id = %d",
			$portal_id
		);
		$db->ExecuteMaster($sql);
		
		return TRUE;
	}
	
	/**
	 * @param string $session_id
	 * @param integer $portal_id
	 * @return Model_CommunitySession
	 */
	static private function create($session_id, $portal_id) {
		$db = DevblocksPlatform::services()->database();

		$session = new Model_CommunitySession();
		$session->session_id = $session_id;
		$session->portal_id = $portal_id;
		$session->created = time();
		$session->updated = time();
		$session->csrf_token = CerberusApplication::generatePassword(128);
		$session->nonce = sha1($session->csrf_token);
		
		$sql = sprintf("INSERT INTO community_session (session_id, portal_id, created, updated, csrf_token, properties) ".
			"VALUES (%s, %d, %d, %d, %s, '')",
			$db->qstr($session->session_id),
			$session->portal_id,
			$session->created,
			$session->updated,
			$db->qstr($session->csrf_token)
		);
		$db->ExecuteMaster($sql);
		
		self::gc(); // garbage collection
		
		return $session;
	}
	
	static private function gc() {
		$db = DevblocksPlatform::services()->database();
		$sql = sprintf("DELETE FROM community_session WHERE updated < %d",
			(time()-(60*60)) // 1 hr
		);
		$db->ExecuteMaster($sql);
	}
};

class Model_CommunitySession {
	public $session_id = '';
	public $portal_id = 0;
	public $created = 0;
	public $updated = 0;
	public $csrf_token = '';
	public $nonce = '';
	
	private $_properties = [];
	private $_active_contact = null;

	function getActiveContact() : ?Model_Contact {
		if(is_null($this->_active_contact)) {
			if (!($active_contact_id = $this->getProperty('sc_login_contact_id', null)))
				return null;
			
			if (!($active_contact = DAO_Contact::get($active_contact_id)))
				return null;
			
			// The password changed since this session signed in
			if(!hash_equals(self::_getAuthFingerprint($active_contact), strval($this->getProperty('sc_login_auth', '')))) {
				$this->logout();
				return null;
			}
			
			$this->_active_contact = $active_contact;
		}
		
		return $this->_active_contact;
	}
	
	/**
	 * Identifies the password a session signed in with. A contact without a password (e.g. LDAP) has a
	 * constant fingerprint.
	 */
	private static function _getAuthFingerprint(Model_Contact $contact) : string {
		return hash('sha256', strval($contact->auth_password));
	}
	
	/**
	 * The model must have the contact's current `auth_password`, or the session ends on its next request.
	 */
	function login(Model_Contact $contact) {
		if(empty($contact) || empty($contact->id)) {
			$this->logout();
			return;
		}
		
		$auth_fingerprint = self::_getAuthFingerprint($contact);
		
		// A new sign-in gets a new session ID and CSRF token
		if(($previous_contact_id = $this->getProperty('sc_login_contact_id')) != $contact->id) {
			// Nothing a previous contact left in the session carries over to this one
			if($previous_contact_id)
				$this->_clearContactProperties();
			
			ChPortalHelper::rotateSession($this);
			
		// So does a new password, since someone else may have a copy of this session's cookie
		} elseif($this->getProperty('sc_login_auth') !== $auth_fingerprint) {
			ChPortalHelper::rotateSession($this);
		}
		
		$this->setProperty('sc_login_contact_id', (int)$contact->id);
		$this->setProperty('sc_login_auth', $auth_fingerprint);
		
		DAO_Contact::update($contact->id, [
			DAO_Contact::LAST_LOGIN_AT => time(),
		]);
	}
	
	function logout() {
		if($this->getProperty('sc_login_contact_id')) {
			$this->_clearContactProperties();
			ChPortalHelper::rotateSession($this);
		}
		
		$this->_active_contact = null;
		$this->setProperty('sc_login_contact_id', null);
	}
	
	/**
	 * Drop everything a signed-in contact left in the session (stored worklists, unsent contact form
	 * content, pending changes), keeping only what the login flow itself needs.
	 */
	private function _clearContactProperties() : void {
		$this->_properties = array_intersect_key(
			$this->_properties,
			array_flip(['login.original_path', 'login_method'])
		);
		
		$this->_active_contact = null;
		
		// Forget any worklists already loaded in this request
		if(class_exists('UmScAbstractViewLoader', false))
			UmScAbstractViewLoader::$views = null;
		
		DAO_CommunitySession::save($this);
	}
	
	function setProperties($properties) {
		$this->_properties = $properties;
	}
	
	function getProperties() {
		return $this->_properties;
	}
	
	function setProperty($key, $value) {
		if(null==$value) {
			unset($this->_properties[$key]);
		} else {
			$this->_properties[$key] = $value;
		}
		DAO_CommunitySession::save($this);
	}
	
	function getProperty($key, $default = null) {
		return isset($this->_properties[$key]) ? $this->_properties[$key] : $default;
	}
	
	function destroy() {
		$this->_properties = [];
		DAO_CommunitySession::delete($this->session_id, $this->portal_id);
	}
};
