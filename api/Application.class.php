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
/*
 * IMPORTANT LICENSING NOTE from your friends at Cerb
 *
 * Sure, it would be really easy to just cheat and edit this file to use
 * Cerb without paying for a license.  We trust you anyway.
 *
 * It takes a significant amount of time and money to develop, maintain,
 * and support high-quality enterprise software with a dedicated team.
 * For Cerb's entire history we've avoided taking money from outside
 * investors, and instead we've relied on actual sales from satisfied
 * customers to keep the project running.
 *
 * We've never believed in hiding our source code out of paranoia over not
 * getting paid.  We want you to have the full source code and be able to
 * make the tweaks your organization requires to get more done -- despite
 * having less of everything than you might need (time, people, money,
 * energy).  We shouldn't be your bottleneck.
 *
 * As a legitimate license owner, your feedback will help steer the project.
 * We'll also prioritize your issues, and work closely with you to make sure
 * your teams' needs are being met.
 *
 * - Jeff Standen and Dan Hildebrandt
 *	 Founders at Webgroup Media LLC; Developers of Cerb
 */
const APP_BUILD = 2026123102;
const APP_VERSION = '12.0.13';

define("APP_MAIL_PATH", APP_STORAGE_PATH . '/mail/');

require_once(APP_PATH . "/api/Extension.class.php");

// App Scope ClassLoading
$path = APP_PATH . '/api/app/';

DevblocksPlatform::registerClasses($path . 'Mail.php', array(
	'CerberusMail',
));

DevblocksPlatform::registerClasses($path . 'Parser.php', array(
	'CerberusParser',
	'CerberusParserMessage',
	'CerberusParserModel',
	'ParserFile',
	'ParserFileBuffer',
));

DevblocksPlatform::registerClasses($path . 'Update.php', array(
	'ChUpdateController',
));

class CerbPriorityQueueDesc extends SplPriorityQueue {
	function compare(mixed $priority1, mixed $priority2): int {
		if($priority1 === $priority2) return 0;
		return $priority1 < $priority2 ? 1 : -1;
	}
}

enum CerbErrorReason {
	case AccessDenied;
	case AccessDeniedToken;
	case DatabaseConnectionError;
	case NoContent;
	case NotFound;
	case SessionExpired;
	case UnknownError;
	
	public function getErrorMessage() : array {
		return match ($this) {
			self::AccessDenied => [
				'code' => 403,
				'template' => '403_access_denied',
			],
			self::AccessDeniedToken => [
				'code' => 401,
				'template' => '401_access_denied_token',
			],
			self::DatabaseConnectionError => [
				'code' => 503,
				'template' => '503_database_connection_error',
			],
			self::NoContent => [
				'code' => 200,
				'template' => '204_no_content',
			],
			self::NotFound => [
				'code' => 404,
				'template' => '404_not_found',
			],
			self::SessionExpired => [
				'code' => 401,
				'template' => '401_session_expired',
			],
			default => [
				'code' => 500,
				'template' => '500_unknown',
			],
		};
	}
}

/**
 * Application-level Facade
 */
class CerberusApplication extends DevblocksApplication {
	private static $_active_worker = null;
	private static $_login_state = null;

	/**
	 * @return CerberusVisit
	 */
	static function getVisit() {
		$session = DevblocksPlatform::services()->session();
		return $session->getVisit();
	}

	static function setActiveWorker($worker) {
		self::$_active_worker = $worker;
	}

	/**
	 * @return Model_Worker
	 */
	static function getActiveWorker() {
		// An explicit worker doesn't need a session (e.g. cron running a queue job as the worker who queued it)
		if(isset(self::$_active_worker))
			return self::$_active_worker;

		if(DevblocksPlatform::isStateless())
			return null;

		$visit = self::getVisit();
		return (null != $visit)
			? $visit->getWorker()
			: null
			;
	}
	
	static function getCspPolicy() : string {
		return sprintf("default-src 'self' %s; img-src 'self' data: blob: %s; script-src 'self' %s %s; frame-src 'self' %s; style-src 'self' %s %s; media-src 'self' blob: %s; object-src %s;",
			APP_SECURITY_CSP_DEFAULT_SRC,
			APP_SECURITY_CSP_IMG_SRC,
			sprintf("'nonce-%s'", DevblocksPlatform::getRequestNonce()), // script-src
			APP_SECURITY_CSP_SCRIPT_SRC,
			APP_SECURITY_CSP_FRAME_SRC,
			"'unsafe-inline'", // style-src
			APP_SECURITY_CSP_STYLE_SRC,
			APP_SECURITY_CSP_MEDIA_SRC,
			APP_SECURITY_CSP_OBJECT_SRC ?: "'none'"
		);
	}
	
	static function getWorkersByAtMentionsText($text, $with_searches=true) {
		$workers = [];

		if(false !== ($at_mentions = DevblocksPlatform::parseAtMentionString($text))) {
			$workers = DAO_Worker::getByAtMentions($at_mentions, $with_searches);
		}

		return $workers;
	}

	static function getWorkerPickerData($population, $sample, $group_id=0, $bucket_id=0) {
		$cache = DevblocksPlatform::services()->cache();
		
		$cache_key_responsibilities = sprintf('watchers:responsibilities:%d', $group_id);
		$cache_key_workloads = 'watchers:workloads';
		
		// Shared objects

		$online_workers = DAO_Worker::getOnlineWithoutIdle();
		
		if(null === ($group_responsibilities = $cache->load($cache_key_responsibilities))) {
			$group_responsibilities = DAO_Group::getResponsibilities($group_id);
			$cache->save($group_responsibilities, $cache_key_responsibilities, [], 300);
		}
		
		$bucket_responsibilities = $group_responsibilities[$bucket_id] ?? [];
		
		if(null === ($workloads = $cache->load($cache_key_workloads))) {
			$workloads = DAO_Worker::getWorkloads();
			$cache->save($workloads, $cache_key_workloads, [], 300);
		}

		// Workers

		$picker_workers = [
			'sample' => [],
			'population' => [],
		];
		
		$worker_meta = [];

		// Bulk load population statistics
		foreach($population as $worker) { /* @var Model_Worker $worker */
			$worker_meta[$worker->id] = [
				'is_selected' => array_key_exists($worker->id, $sample),
				'is_online' => array_key_exists($worker->id, $online_workers),
				'workload' => $workloads[$worker->id] ?? [],
				'responsibility' => $bucket_responsibilities[$worker->id] ?? 0,
			];
		}

		// Sort population by score
		uasort($population, function($a, $b) use ($worker_meta) {
			if($worker_meta[$a->id]['responsibility'] == $worker_meta[$b->id]['responsibility'])
				return 0;

			return ($worker_meta[$a->id]['responsibility'] < $worker_meta[$b->id]['responsibility']) ? 1 : -1;
		});

		// Set sample
		foreach($sample as &$worker) {
			if(!isset($population[$worker->id]))
				continue;

			$picker_workers['sample'][$worker->id] = $worker;
			unset($population[$worker->id]);
		}
		unset($worker);

		// Set remaining population
		foreach($population as &$worker) {
			$picker_workers['population'][$worker->id] = $worker;
		}
		unset($worker);

		// Return a result object
		return [
			'show_responsibilities' => !empty($group_id),
			'workers' => $picker_workers,
			'worker_meta' => $worker_meta,
		];
	}

	static function getAtMentionsWorkerDictionaryJson($with_searches=true) {
		$workers = DAO_Worker::getAllActive();
		$list = [];
		
		if(false != ($active_worker = CerberusApplication::getActiveWorker())) {
			$searches = DAO_ContextSavedSearch::getUsableByActor($active_worker, CerberusContexts::CONTEXT_WORKER);

			foreach($searches as $search) {
				if(empty($search->tag))
					continue;

				$list[DevblocksPlatform::strLower($search->tag)] = array(
					'id' => $search->id,
					'name' => DevblocksPlatform::strEscapeHtml($search->name),
					'email' => DevblocksPlatform::strEscapeHtml(null),
					'title' => DevblocksPlatform::strEscapeHtml(null),
					'at_mention' => DevblocksPlatform::strEscapeHtml($search->tag),
					'_index' => DevblocksPlatform::strEscapeHtml($search->name . ' ' . $search->tag),
				);
			}
		}
		
		foreach($workers as $worker) {
			if(empty($worker->at_mention_name))
				continue;
			
			$list[DevblocksPlatform::strLower($worker->at_mention_name)] = array(
				'id' => $worker->id,
				'name' => DevblocksPlatform::strEscapeHtml($worker->getName()),
				'email_id' => $worker->email_id,
				'title' => DevblocksPlatform::strEscapeHtml($worker->title),
				'at_mention' => DevblocksPlatform::strEscapeHtml($worker->at_mention_name),
				'_index' => DevblocksPlatform::strEscapeHtml($worker->getName() . ' ' . $worker->at_mention_name),
			);
		}

		return json_encode(array_values($list));
	}

	/**
	 *
	 * @param string $uri
	 * @return DevblocksExtensionManifest or NULL
	 */
	static function getPageManifestByUri($uri) {
		$pages = DevblocksPlatform::getExtensions('cerberusweb.page', false, false);
		foreach($pages as $manifest) { /* @var $manifest DevblocksExtensionManifest */
			if(0 == strcasecmp($uri ?? '', $manifest->params['uri'] ?? '')) {
				return $manifest;
			}
		}
		return NULL;
	}

	static function processRequest(DevblocksHttpRequest $request) {
		/**
		 * Override the 'update' URI since we can't count on the database
		 * being populated from XML beforehand when /update loads it.
		 */
		if(!$request->is_ajax && isset($request->path[0]) && 0 == strcasecmp($request->path[0],'update')) {
			if(null != ($update_controller = new ChUpdateController(null)))
				$update_controller->handleRequest($request);

		} else {
			// Hand it off to the platform
			DevblocksPlatform::processRequest($request);
		}
	}

	static function isCerbCloud() : bool {
		return defined('CERB_CLOUD_SUBDOMAIN');
	}
	
	static function getCerbCloudSubscriber() : string {
		return defined('CERB_CLOUD_SUBSCRIBER') ? strval(constant('CERB_CLOUD_SUBSCRIBER')) : '';
	}
	
	static function checkRequirements() : array {
		$errors = [];

		// Privileges

		// Make sure the temporary directories of Devblocks are writeable.
		if(!is_writeable(APP_TEMP_PATH)) {
			$errors[] = APP_TEMP_PATH ." is not writeable by the webserver.  Please adjust permissions and reload this page.";
		}

		if(!file_exists(APP_SMARTY_COMPILE_PATH)) {
			@mkdir(APP_SMARTY_COMPILE_PATH);
		}

		if(!file_exists(APP_PATH . "/vendor/")) {
			$errors[] = APP_PATH . "/vendor/" ." doesn't exist. Did you run `composer install` first?";
		}

		if(!is_writeable(APP_SMARTY_COMPILE_PATH)) {
			$errors[] = APP_SMARTY_COMPILE_PATH . " is not writeable by the webserver.  Please adjust permissions and reload this page.";
		}

		if(!file_exists(APP_TEMP_PATH . "/cache")) {
			@mkdir(APP_TEMP_PATH . "/cache");
		}

		if(!is_writeable(APP_TEMP_PATH . "/cache/")) {
			$errors[] = APP_TEMP_PATH . "/cache/" . " is not writeable by the webserver.  Please adjust permissions and reload this page.";
		}

		if(!is_writeable(APP_STORAGE_PATH)) {
			$errors[] = APP_STORAGE_PATH ." is not writeable by the webserver.  Please adjust permissions and reload this page.";
		}

		if(!is_writeable(APP_STORAGE_PATH . "/mail/new/")) {
			$errors[] = APP_STORAGE_PATH . "/mail/new/" ." is not writeable by the webserver.  Please adjust permissions and reload this page.";
		}

		if(!is_writeable(APP_STORAGE_PATH . "/mail/fail/")) {
			$errors[] = APP_STORAGE_PATH . "/mail/fail/" ." is not writeable by the webserver.  Please adjust permissions and reload this page.";
		}

		// Requirements

		// PHP Version
		if(version_compare(PHP_VERSION,"8.5") < 0) {
			$errors[] = sprintf("Cerb %s requires PHP 8.5 or later. Your server PHP version is %s",
				APP_VERSION,
				PHP_VERSION
			);
		}

		// Mailparse version
		if(version_compare(phpversion('mailparse'),"3.1.3") < 0) {
			$errors[] = sprintf("Cerb %s requires mailparse 3.1.3 or later. Your mailparse extension version is %s",
				APP_VERSION,
				phpversion('mailparse')
			);
		}

		// File Uploads
		$ini_file_uploads = ini_get("file_uploads");
		if(!($ini_file_uploads == 1 || strcasecmp($ini_file_uploads,"on")==0)) {
			$errors[] = 'file_uploads is disabled in your php.ini file. Please enable it.';
		}

		// Memory Limit
		$memory_limit = ini_get("memory_limit");
		if(!($memory_limit == '' || $memory_limit == -1)) { // empty string means failure or not defined, assume no compiled memory limits
			$ini_memory_limit = DevblocksPlatform::parseBytesString($memory_limit);
			if($ini_memory_limit < 16777216) {
				$errors[] = 'memory_limit must be 16M or larger (32M recommended) in your php.ini file.  Please increase it.';
			}
		}

		// Extension: MySQLi
		if(!extension_loaded("mysqli")) {
			$errors[] = "The 'mysqli' PHP extension is required.  Please enable it.";
		}

		// Extension: MySQLnd
		if(!extension_loaded("mysqlnd")) {
			$errors[] = "The 'mysqlnd' PHP extension is required.  Please enable it.";
		}

		// Extension: Sessions
		if(!extension_loaded("session")) {
			$errors[] = "The 'Session' PHP extension is required.  Please enable it.";
		}

		// Extension: cURL
		if(!extension_loaded("curl")) {
			$errors[] = "The 'cURL' PHP extension is required.  Please enable it.";
		}

		// Extension: PCRE
		if(!extension_loaded("pcre")) {
			$errors[] = "The 'PCRE' PHP extension is required.  Please enable it.";
		}

		// Extension: GD
		if(!extension_loaded("gd") && function_exists('imagettfbbox')) {
			$errors[] = "The 'GD' PHP extension (with FreeType library support) is required.  Please enable them.";
		}

		// Extension: MailParse
		if(!extension_loaded("mailparse")) {
			$errors[] = "The 'MailParse' PHP extension is required.  Please enable it.";
		}

		// Extension: mbstring
		if(!extension_loaded("mbstring")) {
			$errors[] = "The 'mbstring' PHP extension is required.  Please enable it.";
		}

		// Extension: XML
		if(!extension_loaded("xml")) {
			$errors[] = "The 'XML' PHP extension is required.  Please enable it.";
		}

		// Extension: SimpleXML
		if(!extension_loaded("simplexml")) {
			$errors[] = "The 'SimpleXML' PHP extension is required.  Please enable it.";
		}

		// Extension: DOM
		if(!extension_loaded("dom")) {
			$errors[] = "The 'DOM' PHP extension is required.  Please enable it.";
		}

		// Extension: SPL
		if(!extension_loaded("spl")) {
			$errors[] = "The 'SPL' PHP extension is required.  Please enable it.";
		}

		// Extension: ctype
		if(!extension_loaded("ctype")) {
			$errors[] = "The 'ctype' PHP extension is required.  Please enable it.";
		}

		// Extension: JSON
		if(!extension_loaded("json")) {
			$errors[] = "The 'JSON' PHP extension is required.  Please enable it.";
		}

		// Extension: OpenSSL
		if(!extension_loaded("openssl")) {
			$errors[] = "The 'openssl' PHP extension is required.  Please enable it.";
		}
		
		// Extension: YAML
		if(!extension_loaded("yaml")) {
			$errors[] = "The 'yaml' PHP extension is required.  Please enable it.";
		}

		return $errors;
	}
	
	/**
	 * Verify the database server supports what the patches need before updating. This mirrors the
	 * installer's database tests, since an install upgrading from a much older version may be running
	 * on a server that predates them. Requires a database connection.
	 */
	static function checkDatabaseRequirements() : array {
		$db = DevblocksPlatform::services()->database();
		$engine = $db->escape(APP_DB_ENGINE);
		
		$tests = [
			["DROP TABLE IF EXISTS _update_test_suite", "The database user lacks the DROP privilege."],
			["CREATE TABLE _update_test_suite (id int) ENGINE=" . $engine, sprintf("The database user lacks the CREATE privilege, or the '%s' storage engine is not enabled.", APP_DB_ENGINE)],
			["INSERT INTO _update_test_suite (id) VALUES (1)", "The database user lacks the INSERT privilege."],
			["SELECT id FROM _update_test_suite", "The database user lacks the SELECT privilege."],
			["UPDATE _update_test_suite SET id = 2", "The database user lacks the UPDATE privilege."],
			["DELETE FROM _update_test_suite WHERE id > 0", "The database user lacks the DELETE privilege."],
			["ALTER TABLE _update_test_suite MODIFY COLUMN id int unsigned", "The database user lacks the ALTER privilege."],
			["ALTER TABLE _update_test_suite ADD COLUMN content TEXT, ADD FULLTEXT (content)", "The database engine doesn't support FULLTEXT indexes."],
			// The table must be empty to add the spatial index (must not contain null values)
			["DELETE FROM _update_test_suite", "Failed to empty the test table in the database."],
			["ALTER TABLE _update_test_suite ADD COLUMN pos POINT NOT NULL", "The database engine doesn't support POINT columns."],
			["ALTER TABLE _update_test_suite ADD SPATIAL INDEX (pos)", "The database engine doesn't support SPATIAL indexes."],
			["DROP TABLE IF EXISTS _update_test_suite", "The database user lacks the DROP privilege."],
			["CREATE TEMPORARY TABLE IF NOT EXISTS _update_test_suite_tmp (id int) ENGINE=" . $engine, "The database user lacks the CREATE TEMPORARY TABLES privilege."],
			["DROP TABLE IF EXISTS _update_test_suite_tmp", "The database user lacks the DROP privilege."],
		];
		
		foreach($tests as [$sql, $error]) {
			if(false === $db->ExecuteMaster($sql)) {
				// Don't leave the test table behind
				$db->ExecuteMaster("DROP TABLE IF EXISTS _update_test_suite");
				return [$error];
			}
		}
		
		return [];
	}
	
	public static function respondWithErrorReason(CerbErrorReason $reason, $skip_session=false) : never {
		$tpl = DevblocksPlatform::services()->template();
		$settings = DevblocksPlatform::services()->pluginSettings();
		$translate = DevblocksPlatform::getTranslationService();
		
		$tpl->assign('settings', $settings);
		$tpl->assign('translate', $translate);
		
		$pref_dark_mode = 1;

		if(in_array($reason, [CerbErrorReason::SessionExpired, CerbErrorReason::DatabaseConnectionError]))
			$skip_session = true;

		if(!$skip_session) {
			$tpl->assign('session', $_SESSION ?? []);
			if(($active_worker = CerberusApplication::getActiveWorker())) {
				$pref_dark_mode = DAO_WorkerPref::get($active_worker->id, 'dark_mode', 0);
			}
		}
		
		$tpl->assign('pref_dark_mode', $pref_dark_mode);
		
		$error_message = $reason->getErrorMessage();
		$error_template = DevblocksPlatform::strAlphaNum($error_message['template'] ?? '', '_');
		$tpl->assign('error_template', $error_template);
		
		$message = $tpl->fetch('devblocks:cerberusweb.core::error_page.tpl');
		DevblocksPlatform::dieWithHttpErrorHtml($message, $error_message['code'] ?? 500);
	}
	
	static function kataSchemas() : _CerbApplication_KataSchemas {
		return new _CerbApplication_KataSchemas();
	}
	
	static function kataAutocompletions() : _CerbApplication_KataAutocompletions {
		return new _CerbApplication_KataAutocompletions();
	}
	
	static function packages() {
		return new _CerbApplication_Packages();
	}
	
	static function update() {
		// Update the platform
		if(!DevblocksPlatform::update())
			throw new Exception("Couldn't update Devblocks.");

		// Read in plugin information from the filesystem to the database
		DevblocksPlatform::readPlugins();

		// Clean up missing plugins
		DAO_Platform::cleanupPluginTables();
		DAO_Platform::maint();

		// Registry
		$plugins = DevblocksPlatform::getPluginRegistry();

		// Update the application core (version by version)
		if(!isset($plugins['cerberusweb.core']))
			throw new Exception("Couldn't read application manifest.");

		$plugin_patches = [];

		// Load patches
		foreach($plugins as $p) { /* @var $p DevblocksPluginManifest */
			if('devblocks.core'==$p->id)
				continue;

			// Don't patch disabled plugins
			if($p->enabled) {
				// Ensure that the plugin requirements match, or disable
				if(!$p->checkRequirements()) {
					$p->setEnabled(false);
					continue;
				}

				$plugin_patches[$p->id] = $p->getPatches();
			}
		}

		$core_patches = $plugin_patches['cerberusweb.core'];
		unset($plugin_patches['cerberusweb.core']);

		/*
		 * For each core release, patch plugins in dependency order
		 */
		foreach($core_patches as $patch) { /* @var $patch DevblocksPatch */
			if(!file_exists($patch->getFilename()))
				throw new Exception("Missing application patch: ".$patch->getFilename());

			$version = $patch->getVersion();

			if(!$patch->run())
				throw new Exception("Application patch failed to apply: ".$patch->getFilename());

			// Patch this version and then patch plugins up to this version
			foreach($plugin_patches as $plugin_id => $patches) {
				$pass = true;
				foreach($patches as $k => $plugin_patch) {
					// Recursive patch up to _version_
					if($pass && version_compare($plugin_patch->getVersion(), $version, "<=")) {
						if($plugin_patch->run()) {
							unset($plugin_patches[$plugin_id][$k]);
						} else {
							$plugins[$plugin_id]->setEnabled(false);
							$pass = false;
						}
					}
				}
			}
		}

		return TRUE;
	}
	
	static function initBundledResources($force=false) {
		// Load packages
		CerberusApplication::packages()->importToLibraryFromPath(APP_PATH . '/features/cerberusweb.core/packages/library/');
		
		// Load automations
		if($force || 0 == DAO_Automation::count()) {
			$dir = new DirectoryIterator(realpath(APP_PATH . '/features/cerberusweb.core/assets/automations/'));
			$iter = new IteratorIterator($dir);
			$regex = new RegexIterator($iter, '/^.+\.json/i', RegexIterator::MATCH);
			
			foreach($regex as $o) {
				if(is_null($o) || false === ($automation_data = json_decode(file_get_contents($o->getPathname()), true)))
					continue;
				
				DAO_Automation::importFromJson($automation_data);
				
				unset($automation_data);
			}
		}
		
		// Load resources
		if($force || 0 == DAO_Resource::count()) {
			$dir = new DirectoryIterator(realpath(APP_PATH . '/features/cerberusweb.core/assets/resources/'));
			$iter = new IteratorIterator($dir);
			$regex = new RegexIterator($iter, '/^.+\.json/i', RegexIterator::MATCH);
			
			foreach($regex as $o) {
				if(is_null($o) || false === ($resource_data = json_decode(file_get_contents($o->getPathname()), true)))
					continue;
				
				DAO_Resource::importFromJson($resource_data);
				
				unset($resource_data);
			}
		}
		
		// Load bundled agent filesystems (self-gating on each volume's manifest hash, not a row count)
		\Cerb\Agent\FilesystemAssets::syncAll($force);

		// Workflows
		
		DevblocksPlatform::registerClasses(APP_PATH . '/api/app/Mail.php', [
			'CerberusMail',
		]);
		
		$bundled_workflows = [
			'cerb.ai.agent',
			'cerb.auto_dispatcher',
			'cerb.auto_responder',
			'cerb.capture_feedback',
			'cerb.demo.data',
			'cerb.email.auto_watcher',
			'cerb.email.dmarc_reports',
			'cerb.email.org_by_hostname',
			'cerb.email.pgp_inline',
			'cerb.integrations.aws_bedrock.profile_images',
			'cerb.integrations.deepl.translate',
			'cerb.integrations.gitlab.issues',
			'cerb.integrations.ipstack',
			'cerb.integrations.slack.notifications',
			'cerb.login.terms_of_use',
			'cerb.notifications.mention_emailer',
			'cerb.quickstart',
			'cerb.records.reminders',
			'cerb.satisfaction.surveys',
			'cerb.search.simple',
			'cerb.sla',
			'cerb.tutorial',
		];
		
		foreach($bundled_workflows as $bundled_workflow) {
			if(($was_workflow = DAO_Workflow::getByName($bundled_workflow))) {
				$error = null;
				$new_workflow = new Model_Workflow();
				$new_workflow->config_kata = $was_workflow->config_kata;
				$new_workflow->workflow_kata = file_get_contents(APP_PATH . '/features/cerberusweb.core/workflows/' . $bundled_workflow . '.kata');
				
				if(false === ($new_props = $new_workflow->getMetadataFromTemplate()))
					$new_props = [];
				
				if(0 !== Model_Workflow::compareVersion($was_workflow->version, $new_props['version'] ?? '')) {
					DevblocksPlatform::services()->workflow()->import($new_workflow, null, $error);
				}
			}
		}
	}
	
	static function sendEmailTemplate($email, $template_id, $values) : bool {
		$tpl_builder = DevblocksPlatform::services()->templateBuilder();
		$sender_addresses = DAO_Address::getLocalAddresses();
		
		$templates = DevblocksPlatform::getPluginSetting('cerberusweb.core', CerberusSettings::MAIL_AUTOMATED_TEMPLATES, '', true);
		$default_templates = json_decode(CerberusSettingsDefaults::MAIL_AUTOMATED_TEMPLATES, true);
		
		if(!isset($templates[$template_id]) && !isset($default_templates[$template_id]))
			return false;
		
		$default_template = $default_templates[$template_id] ?? [];
		
		if(!($template = $templates[$template_id] ?? null))
			$template = $default_template;

		$send_from_id = ($template['send_from_id'] ?? null) ?: ($default_template['send_from_id'] ?? null);
		$send_as = ($template['send_as'] ?? null) ?: ($default_template['send_as'] ?? null);
		$subject = ($template['subject'] ?? null) ?: ($default_template['subject'] ?? null);
		$body = ($template['body'] ?? null) ?: ($default_template['body'] ?? null);
		
		if(!$send_from_id || !(@$send_from = $sender_addresses[$send_from_id]))
			$send_from = DAO_Address::getDefaultLocalAddress();
		
		$send_as = $tpl_builder->build($send_as, $values);
		$subject = $tpl_builder->build($subject, $values);
		$body = $tpl_builder->build($body, $values);
		
		if(empty($subject) || empty($body))
			return false;
		
		CerberusMail::quickSend($email, $subject, $body, $send_from->email, $send_as, is_sensitive: true);
		
		return true;
	}

	/**
	 *
	 * @param integer $length
	 * @return string
	 * @test CerberusApplicationTest
	 */
	static function generatePassword($length=8, $chars='ABCDEFGHJKLMNPQRSTUVWXYZ123456789') {
		$len = strlen($chars)-1;
		$password = '';

		for($x=0;$x<$length;$x++) {
			$password .= $chars[random_int(0, $len)];
		}

		return $password;
	}

	/**
	 * @return string a unique ticket mask
	 */
	static function generateTicketMask($pattern = null) {
		$pattern = trim(strval($pattern));

		if(empty($pattern))
			$pattern = trim(strval(DevblocksPlatform::getPluginSetting('cerberusweb.core', CerberusSettings::TICKET_MASK_FORMAT)));
		if(empty($pattern))
			$pattern = CerberusSettingsDefaults::TICKET_MASK_FORMAT;

		$letters = "ABCDEFGHIJKLMNPQRSTUVWXYZ";
		$numbers = "123456789";
		$denylist_3ltr = 'ANL|ASS|BBW|BLO|BUT|CMN|CNT|COC|COK|COQ|CUM|DIC|DIK|DIQ|FAG|FAT|FME|FML|FNU|FUK|FUQ|GAG|GAY|GFY|JAP|JIZ|JUG|JZZ|KKK|KOK|MLF|MUF|NGR|NIG|NIP|PDO|PED|PEE|PEG|PMS|POO|PUS|RIM|SEX|SHT|SMN|SNM|SUC|SUK|SUX|SXY|TIT|VAG|WET|WTF|XXX';

		do {
			$mask = "";
			$bytes = str_split($pattern, 1);
			$literal = false;
			$is_profane = false;

			if(is_array($bytes))
			foreach($bytes as $byte) {
				$append = '';

				switch(DevblocksPlatform::strUpper($byte)) {
					case '{':
						$literal = true;
						$byte = '';
						break;
					case '}':
						$literal = false;
						break;
					case 'L':
						$append .= substr($letters,random_int(0,strlen($letters)-1),1);
						break;
					case 'N':
						$append .= substr($numbers,random_int(0,strlen($numbers)-1),1);
						break;
					case 'C': // L or N
						if(random_int(0,100) >= 50) { // L
							$append .= substr($letters,random_int(0,strlen($letters)-1),1);
						} else { // N
							$append .= substr($numbers,random_int(0,strlen($numbers)-1),1);
						}
						break;
					case 'Y':
						$append .= date('Y');
						break;
					case 'M':
						$append .= date('m');
						break;
					case 'D':
						$append .= date('d');
						break;
					default:
						$append .= $byte;
						break;
				}

				if($literal) {
					$mask .= $byte;
				} else {
					$mask .= $append;
				}
			}

			$mask = DevblocksPlatform::strUpper(DevblocksPlatform::strAlphaNum($mask,'\-'));
			
			if(preg_match('#' . $denylist_3ltr . '#', $mask)) {
				$is_profane = true;
			}
			
		} while($is_profane || null != DAO_Ticket::getTicketIdByMask($mask));

		if(empty($mask)) {
			return self::generateTicketMask(CerberusSettingsDefaults::TICKET_MASK_FORMAT);
		}

		return $mask;
	}

	static function generateTicketMaskCardinality($pattern = null) {
		if(empty($pattern))
			$pattern = DevblocksPlatform::getPluginSetting('cerberusweb.core', CerberusSettings::TICKET_MASK_FORMAT);
		if(empty($pattern))
			$pattern = CerberusSettingsDefaults::TICKET_MASK_FORMAT;

		$combinations = 1;
		$bytes = str_split($pattern, 1);
		$literal = false;

		if(is_array($bytes))
		foreach($bytes as $byte) {
			$mul = 1;
			switch(DevblocksPlatform::strUpper($byte)) {
				case '{':
					$literal = true;
					break;
				case '}':
					$literal = false;
					break;
				case 'L':
					$mul *= 25;
					break;
				case 'N':
					$mul *= 9;
					break;
				case 'C': // L or N
					$mul *= 34;
					break;
				case 'Y':
					$mul *= 1;
					break;
				case 'M':
					$mul *= 12;
					break;
				case 'D':
					$mul *= 30;
					break;
				default:
					break;
			}

			if(!$literal)
				$combinations = round($combinations*$mul,0);
		}

		return $combinations;
	}

	/**
	 * Generate an RFC-compliant Message-ID
	 *
	 * @return string
	 * @test CerberusApplicationTest
	 */
	static function generateMessageId() {
		$hostname = DevblocksPlatform::getHostname();

		$id_left = md5(getmypid().'.'.time().'.'.uniqid(mt_rand(), true));

		$message_id = sprintf('<%s@%s>', $id_left, $hostname);
		return $message_id;
	}

	/**
	 * Save form-uploaded files as Cerb attachments, with dupe detection.
	 *
	 * @param array $files
	 * @return array
	 */
	static function saveHttpUploadedFiles($files) {
		$file_ids = [];

		// Sanitize
		if(!isset($files['name']) || !isset($files['tmp_name']))
			return false;

		// Convert a single file upload into an array
		if(!is_array($files['name'])) {
			$files['name'] = array($files['name']);
			$files['type'] = array($files['type']);
			$files['tmp_name'] = array($files['tmp_name']);
			$files['error'] = array($files['error']);
			$files['size'] = array($files['size']);
		}

		if (is_array($files) && !empty($files)) {
			reset($files);
			foreach($files['tmp_name'] as $idx => $file) {
				if(empty($file) || empty($files['name'][$idx]) || !file_exists($file))
					continue;

				// Dupe detection
				$sha1_hash = sha1_file($file) ?? null;

				if(false == ($file_id = DAO_Attachment::getBySha1Hash($sha1_hash, $files['size'][$idx], $files['type'][$idx]))) {
					$fields = array(
						DAO_Attachment::NAME => $files['name'][$idx],
						DAO_Attachment::MIME_TYPE => $files['type'][$idx],
						DAO_Attachment::STORAGE_SHA1HASH => $sha1_hash,
					);
					$file_id = DAO_Attachment::create($fields);

					// Content
					if(null !== ($fp = fopen($file, 'rb'))) {
						Storage_Attachments::put($file_id, $fp);
						fclose($fp);
					}
				}

				// Save results
				if($file_id)
					$file_ids[] = intval($file_id);

				@unlink($file);
			}
		}

		return $file_ids;
	}
	
	public static function serviceTokenHasScope(string $scope, array $scopes) : bool {
		// If this is a nested scope, check the parent first
		if(str_contains($scope, ':')) {
			$parent_scope = DevblocksPlatform::services()->string()->strBefore($scope, ':');
			if(in_array($parent_scope, $scopes))
				return true;
		}
		
		return in_array($scope, $scopes);
	}
	
	public static function isRequestAuthorized(string $scope, bool $allow_client_ips=true, bool $allow_admin_sessions=false) : string|false {
		$settings = DevblocksPlatform::services()->pluginSettings();

		// Client IPs (deprecated)

		if($allow_client_ips) {
			$client_ip = DevblocksPlatform::getClientIp();

			$authorized_ips = [];

			if (($instance_ips = DevblocksPlatform::parseCrlfString($settings->get('cerberusweb.core', CerberusSettings::AUTHORIZED_IPS, CerberusSettingsDefaults::AUTHORIZED_IPS))))
				$authorized_ips = $instance_ips;

			if (AUTHORIZED_IPS_DEFAULTS)
				$authorized_ips = array_merge($authorized_ips, DevblocksPlatform::parseCsvString(AUTHORIZED_IPS_DEFAULTS));

			if (DevblocksPlatform::isIpAuthorized($client_ip, $authorized_ips))
				return 'client_ip';
		}

		// Admin session

		if($allow_admin_sessions) {
			$session_token = $_COOKIE[APP_SESSION_NAME] ?? '';

			// Only honor the session cookie when the request was started from Cerb itself or directly
			// by the user (e.g. a typed URL or bookmark). Browsers attach the Lax session cookie to
			// navigations started by other sites, and those can't be trusted as admin intent. Browsers
			// only send Fetch Metadata to trustworthy origins (https), so without it the cookie isn't used.
			$fetch_site = DevblocksPlatform::strLower($_SERVER['HTTP_SEC_FETCH_SITE'] ?? '');

			if(!in_array($fetch_site, ['none', 'same-origin']))
				$session_token = '';

			if($session_token &&($session = DAO_DevblocksSession::getByToken($session_token))) {
				if($session->user_id && !$session->isExpired()) {
					if(($worker = DAO_Worker::get($session->user_id)) && $worker->is_superuser)
						return 'admin_session';
				}
			}
		}

		// Service Tokens
		
		$request_headers = DevblocksPlatform::getHttpHeaders();
		
		// Check Authorization header, then POST
		if(str_contains(DevblocksPlatform::strLower($request_headers['authorization'] ?? ''), 'bearer ')) {
			$request_token = explode(' ', $request_headers['authorization'])[1] ?? null;
		} elseif(is_array($_POST ?? null) && array_key_exists('_authorization', $_POST)) {
			$request_token = strval($_POST['_authorization']);
		} else {
			$request_token = null;
		}
		
		if($request_token) {
			// The master service token doesn't use records (it must function without classloader)
			if(
				defined('APP_SERVICE_TOKEN')
				&& is_string(APP_SERVICE_TOKEN)
				&& APP_SERVICE_TOKEN
				&& hash_equals(APP_SERVICE_TOKEN, (string) $request_token)
				&& defined('APP_SERVICE_TOKEN_SCOPE')
				&& is_string(APP_SERVICE_TOKEN_SCOPE)
				&& APP_SERVICE_TOKEN_SCOPE
			) {
				if(CerberusApplication::serviceTokenHasScope($scope, explode(' ', APP_SERVICE_TOKEN_SCOPE))) {
					// The master token has no record, so it reports under token_id:0. increment() only
					// buffers in memory here (flushed async via the queue), so this stays classloader-free.
					DevblocksPlatform::services()->metrics()->increment(
						'cerb.service.token.uses',
						1,
						[
							'token_id' => 0,
							'scope' => $scope,
							'client_ip' => DevblocksPlatform::getClientIp(),
						]
					);
					return 'access_token';
				}
			}
			
			if(
				class_exists('DAO_ServiceToken')
				&& ($service_token = DAO_ServiceToken::getByToken($request_token))
				&& $service_token->hasScope($scope)
				&& !$service_token->isExpired()
			) {
				// Update last_accessed_at
				DAO_ServiceToken::update($service_token->id, [
					DAO_ServiceToken::LAST_ACCESSED_AT => time(),
				]);
				
				DevblocksPlatform::services()->metrics()->increment(
					'cerb.service.token.uses',
					1,
					[
						'token_id' => $service_token->id,
						'scope' => $scope,
						'client_ip' => DevblocksPlatform::getClientIp(),
					]
				);
				return 'access_token';
			}
		}
		
		return false;
	}
};

class CerbException extends DevblocksException {
};

interface IContextToken {
	static function getValue($context, $context_values);
};

class CerberusContexts {
	private static $_is_caching_loads = false;
	private static $_cache_loads = [];

	private static $_default_actor_stack = [];
	private static $_default_actor_context = null;
	private static $_default_actor_context_id = null;

	private static $_stack = [];
	private static $_stack_max_empty_depth = 0;

	const CONTEXT_APPLICATION = 'cerberusweb.contexts.app';
	const CONTEXT_ACTIVITY_LOG = 'cerberusweb.contexts.activity_log';
	const CONTEXT_ADDRESS = 'cerberusweb.contexts.address';
	const CONTEXT_ATTACHMENT = 'cerberusweb.contexts.attachment';
	const CONTEXT_AUTOMATION = 'cerb.contexts.automation';
	const CONTEXT_AUTOMATION_EVENT = 'cerb.contexts.automation.event';
	const CONTEXT_AUTOMATION_EVENT_LISTENER = 'cerb.contexts.automation.event.listener';
	const CONTEXT_AUTOMATION_RESOURCE = 'cerb.contexts.automation.resource';
	const CONTEXT_AUTOMATION_TIMER = 'cerb.contexts.automation.timer';
	const CONTEXT_BEHAVIOR = 'cerberusweb.contexts.behavior';
	const CONTEXT_BEHAVIOR_NODE = 'cerberusweb.contexts.behavior.node';
	const CONTEXT_BEHAVIOR_SCHEDULED = 'cerberusweb.contexts.behavior.scheduled';
	const CONTEXT_BOT = 'cerberusweb.contexts.bot';
	const CONTEXT_BUCKET = 'cerberusweb.contexts.bucket';
	const CONTEXT_CALENDAR = 'cerberusweb.contexts.calendar';
	const CONTEXT_CALENDAR_EVENT = 'cerberusweb.contexts.calendar_event';
	const CONTEXT_CALENDAR_EVENT_RECURRING = 'cerberusweb.contexts.calendar_event.recurring';
	const CONTEXT_CALL = 'cerberusweb.contexts.call';
	const CONTEXT_CARD_WIDGET = 'cerb.contexts.card.widget';
	const CONTEXT_CLASSIFIER = 'cerberusweb.contexts.classifier';
	const CONTEXT_CLASSIFIER_CLASS = 'cerberusweb.contexts.classifier.class';
	const CONTEXT_CLASSIFIER_ENTITY = 'cerberusweb.contexts.classifier.entity';
	const CONTEXT_CLASSIFIER_EXAMPLE = 'cerberusweb.contexts.classifier.example';
	const CONTEXT_COMMENT = 'cerberusweb.contexts.comment';
	const CONTEXT_CONNECTED_ACCOUNT = 'cerberusweb.contexts.connected_account';
	const CONTEXT_CONNECTED_SERVICE = 'cerberusweb.contexts.connected_service';
	const CONTEXT_CONTACT = 'cerberusweb.contexts.contact';
	const CONTEXT_CONTEXT_AVATAR = 'cerberusweb.contexts.context.avatar';
	const CONTEXT_CURRENCY = 'cerberusweb.contexts.currency';
	const CONTEXT_CUSTOM_FIELD = 'cerberusweb.contexts.custom_field';
	const CONTEXT_CUSTOM_FIELDSET = 'cerberusweb.contexts.custom_fieldset';
	const CONTEXT_CUSTOM_RECORD = 'cerberusweb.contexts.custom_record';
	const CONTEXT_DOMAIN = 'cerberusweb.contexts.datacenter.domain';
	const CONTEXT_DRAFT = 'cerberusweb.contexts.mail.draft';
	const CONTEXT_EMAIL_SIGNATURE = 'cerberusweb.contexts.email.signature';
	const CONTEXT_FEED = 'cerberusweb.contexts.feed';
	const CONTEXT_FEED_ITEM = 'cerberusweb.contexts.feed.item';
	const CONTEXT_FILE_BUNDLE = 'cerberusweb.contexts.file_bundle';
	const CONTEXT_GPG_PRIVATE_KEY = 'cerb.contexts.gpg.private.key';
	const CONTEXT_GPG_PUBLIC_KEY = 'cerberusweb.contexts.gpg_public_key';
	const CONTEXT_GROUP = 'cerberusweb.contexts.group';
	const CONTEXT_KB_ARTICLE = 'cerberusweb.contexts.kb_article';
	const CONTEXT_KB_CATEGORY = 'cerberusweb.contexts.kb_category';
	const CONTEXT_MAIL_TRANSPORT = 'cerberusweb.contexts.mail.transport';
	const CONTEXT_MAILBOX = 'cerberusweb.contexts.mailbox';
	const CONTEXT_MAIL_HTML_TEMPLATE = 'cerberusweb.contexts.mail.html_template';
	const CONTEXT_MAIL_ROUTING_RULE = 'cerb.contexts.mail.routing.rule';
	const CONTEXT_MESSAGE = 'cerberusweb.contexts.message';
	const CONTEXT_METRIC = 'cerb.contexts.metric';
	const CONTEXT_NOTIFICATION= 'cerberusweb.contexts.notification';
	const CONTEXT_OAUTH_APP = 'cerberusweb.contexts.oauth.app';
	const CONTEXT_OPPORTUNITY = 'cerberusweb.contexts.opportunity';
	const CONTEXT_ORG = 'cerberusweb.contexts.org';
	const CONTEXT_PACKAGE = 'cerberusweb.contexts.package.library';
	const CONTEXT_PORTAL = 'cerberusweb.contexts.portal';
	const CONTEXT_PROFILE_TAB = 'cerberusweb.contexts.profile.tab';
	const CONTEXT_PROFILE_WIDGET = 'cerberusweb.contexts.profile.widget';
	const CONTEXT_PROJECT_BOARD = 'cerberusweb.contexts.project.board';
	const CONTEXT_PROJECT_BOARD_COLUMN = 'cerberusweb.contexts.project.board.column';
	const CONTEXT_QUEUE = 'cerb.contexts.queue';
	const CONTEXT_QUEUE_JOB = 'cerb.contexts.queue.job';
	const CONTEXT_REMINDER = 'cerberusweb.contexts.reminder';
	const CONTEXT_RESOURCE = 'cerb.contexts.resource';
	const CONTEXT_ROLE = 'cerberusweb.contexts.role';
	const CONTEXT_SAVED_SEARCH = 'cerberusweb.contexts.context.saved.search';
	const CONTEXT_SEARCH_INDEX = 'cerb.contexts.search.index';
	const CONTEXT_SERVER = 'cerberusweb.contexts.datacenter.server';
	const CONTEXT_SNIPPET = 'cerberusweb.contexts.snippet';
	const CONTEXT_TASK = 'cerberusweb.contexts.task';
	const CONTEXT_TICKET = 'cerberusweb.contexts.ticket';
	const CONTEXT_TIMETRACKING = 'cerberusweb.contexts.timetracking';
	const CONTEXT_TIMETRACKING_ACTIVITY = 'cerberusweb.contexts.timetracking.activity';
	const CONTEXT_TOOLBAR = 'cerb.contexts.toolbar';
	const CONTEXT_TOOLBAR_SECTION = 'cerb.contexts.toolbar.section';
	const CONTEXT_WEBAPI_CREDENTIAL = 'cerberusweb.contexts.webapi.credential';
	const CONTEXT_WEBHOOK_LISTENER = 'cerberusweb.contexts.webhook_listener';
	const CONTEXT_WORKER = 'cerberusweb.contexts.worker';
	const CONTEXT_WORKFLOW = 'cerb.contexts.workflow';
	const CONTEXT_WORKSPACE_PAGE = 'cerberusweb.contexts.workspace.page';
	const CONTEXT_WORKSPACE_TAB = 'cerberusweb.contexts.workspace.tab';
	const CONTEXT_WORKSPACE_WIDGET = 'cerberusweb.contexts.workspace.widget';
	const CONTEXT_WORKSPACE_WORKLIST = 'cerberusweb.contexts.workspace.list';

	public static function setCacheLoads($state) {
		$was_caching_loads = self::$_is_caching_loads;
		self::$_is_caching_loads = ($state ? true : false);

		// Clear the cache when disabled
		if(!self::$_is_caching_loads) {
			self::$_cache_loads = [];
		}
		
		return $was_caching_loads;
	}

	public static function getStack() {
		return self::$_stack;
	}

	public static function pushStack($context) {
		self::$_stack[] = $context;
		return self::$_stack;
	}

	public static function popStack() {
		return array_pop(self::$_stack);
	}
	
	public static function setStackMaxEmptyDepth($n) {
		$n = DevblocksPlatform::intClamp($n, 0, 15);
		
		$was = self::$_stack_max_empty_depth;
		
		self::$_stack_max_empty_depth = $n;
		
		return $was;
	}
	
	public static function getStackMaxEmptyDepth() {
		return self::$_stack_max_empty_depth;
	}

	public static function getContext($context, $context_object, &$labels, &$values, $prefix=null, $nested=false, $skip_labels=false) {
		// Push the stack
		self::$_stack[] = $context;
		
		if(($ctx = Extension_DevblocksContext::getByAlias($context, true))) {
			// If blank, check the cache for a prebuilt context object
			if(is_null($context_object)) {
				$stack_max_empty_depth = CerberusContexts::getStackMaxEmptyDepth();
				
				if($stack_max_empty_depth && count(self::$_stack) > $stack_max_empty_depth) {
					$labels = [];
					$values = ['_context' => $context];
					
				} else {
					$cache = DevblocksPlatform::services()->cache();
					
					$stack = CerberusContexts::getStack();
					array_pop($stack);
					
					$parent = end($stack);
					
					$hash_parent = [
						CerberusContexts::CONTEXT_ADDRESS => [CerberusContexts::CONTEXT_CONTACT, CerberusContexts::CONTEXT_ORG, CerberusContexts::CONTEXT_MAIL_TRANSPORT, CerberusContexts::CONTEXT_WORKER],
						CerberusContexts::CONTEXT_CONTACT => [CerberusContexts::CONTEXT_ADDRESS, CerberusContexts::CONTEXT_ORG],
						CerberusContexts::CONTEXT_MESSAGE => [CerberusContexts::CONTEXT_TICKET],
						CerberusContexts::CONTEXT_ORG => [CerberusContexts::CONTEXT_ADDRESS],
					];
					
					if(!array_key_exists($context, $hash_parent) || !in_array($parent, $hash_parent[$context]))
						$parent = null;
					
					// Hash with the parent we're loading from
					$hash = sha1($context.':'.$parent.':'.json_encode($prefix));
					$cache_key = sprintf("cerb:ctx:%s", $hash);
					$cache_local = true;
					
					$labels = $values = [];
	
					// Cache hit
					if(null !== ($data = $cache->load($cache_key, false, $cache_local))) {
						$labels = $data['labels'];
						$values = $data['values'];
						unset($data);
						
					// Cache miss
					} else {
						$ctx->getContext(null, $labels, $values, $prefix);
						$cache->save(array('labels' => $labels, 'values' => $values), $cache_key, [], 0, $cache_local);
					}
				}
				
			} else {
				// If instance caching is enabled
				if(self::$_is_caching_loads) {
					$hash_context_id = $context_object;
					
					// Hash uniformly (if we have a model, hash as its ID, so an ID only request uses cache)
					if(is_object($context_object) && isset($context_object->id)) {
						$hash_context_id = $context_object->id;
					}
					
					if(is_numeric($hash_context_id))
						$hash_context_id = intval($hash_context_id);
					
					$hash = sha1($context . ':' . $hash_context_id . ':' . $prefix . ':' . ($nested ? 1 : 0));
					
					if(isset(self::$_cache_loads[$hash])) {
						$values = self::$_cache_loads[$hash];

					} else {
						$ctx->getContext($context_object, $labels, $values, $prefix);
						self::$_cache_loads[$hash] = $values;
					}
					
				} else {
					$ctx->getContext($context_object, $labels, $values, $prefix);
					
					if($skip_labels) {
						$labels = [];
						unset($values['_labels']);
						unset($values['_types']);
					}
				}
			}
		}

		if(!$nested) {
			$values['timestamp'] = time();

			// Current worker (Don't add to worker context)
			if($context != CerberusContexts::CONTEXT_WORKER) {
				$active_worker = CerberusApplication::getActiveWorker();
				$merge_token_labels = [];
				$merge_token_values = [];
				self::getContext(self::CONTEXT_WORKER, $active_worker, $merge_token_labels, $merge_token_values, '', true);

				CerberusContexts::merge(
					'worker_',
					'Current:Worker:',
					$merge_token_labels,
					$merge_token_values,
					$labels,
					$values
				);
			}

			// Plugin-provided tokens
			$token_extension_mfts = DevblocksPlatform::getExtensions('cerberusweb.snippet.token', false);
			foreach($token_extension_mfts as $mft) { /* @var $mft DevblocksExtensionManifest */
				$token = $mft->params['token'] ?? null;
				$label = $mft->params['label'] ?? null;
				$contexts = $mft->params['contexts'][0] ?? null;

				if(empty($token) || empty($label) || !is_array($contexts))
					continue;

				if(!isset($contexts[$context]))
					continue;

				if(null != ($ext = $mft->createInstance()) && $ext instanceof IContextToken) {
					/* @var $ext IContextToken */
					$value = $ext->getValue($context, $values);

					if(!empty($value)) {
						$labels['plugin_'.$token] = '(Plugin) '.$label;
						$values['plugin_'.$token] = $value;
					}
				}
			}
		}
		
		// Rename labels
		// [TODO] Phase out $labels
		
		if($skip_labels) {
			unset($values['_labels']);

		} else {
			if(is_array($labels)) {
				$finished = (1 == count(self::$_stack));

				array_walk($labels, function(&$label) use ($finished) {
					$label = strtr(trim($label), ':',' ');

					if($finished) {
						// Condense whitespace in labels
						$label = preg_replace('#\s{2,}#', ' ', $label);
						
						// Title
						$label = DevblocksPlatform::strUpperFirst($label, true);
					}
				});

				if($finished)
					asort($labels);

				$values['_labels'] = $labels;
			}
		}

		// Pop the stack
		array_pop(self::$_stack);
		
		return null;
	}

	public static function scrubTokensWithRegexp(&$labels, &$values, $patterns=[]) {
		foreach($patterns as $pattern) {
			foreach(array_keys($labels) as $token) {
				if(preg_match($pattern, $token)) {
					unset($labels[$token]);
				}
			}
			foreach(array_keys($values) as $token) {
				if(false !== ($pos = strpos($token,'|')))
					$token = substr($token,0,$pos);

				if(preg_match($pattern, $token)) {
					unset($values[$token]);
				}
			}
		}

		return TRUE;
	}

	/**
	 *
	 * @param string $token_prefix
	 * @param array $label_replace
	 * @param array $src_labels
	 * @param array $dst_labels
	 * @param array $src_values
	 * @param array $dst_values
	 * @return void
	 */
	public static function merge($token_prefix, $label_prefix, $src_labels, $src_values, &$dst_labels, &$dst_values) {
		if(is_array($src_labels))
		foreach($src_labels as $token => $label) {
			$dst_labels[$token_prefix.$token] = $label_prefix.$label;
		}

		if(is_array($src_values))
		foreach($src_values as $token => $value) {
			if(in_array($token, array('_labels', '_types'))) {

				switch($token) {
					case '_labels':
						if(!isset($dst_values['_labels']))
							$dst_values['_labels'] = [];

						foreach($value as $key => $label) {
							$dst_values['_labels'][$token_prefix.$key] = $label_prefix.$label;
						}
						break;

					case '_types':
						if(!isset($dst_values['_types']))
							$dst_values['_types'] = [];

						foreach($value as $key => $type) {
							$dst_values['_types'][$token_prefix.$key] = $type;
						}
						break;
				}

			} else {
				$dst_values[$token_prefix.$token] = $value;
			}
		}

		return true;
	}

	// The "actor" context aliases — identity record types that can perform actions and own records.
	// A deliberately compact canonical set (used for polymorphic actor choosers / owner pickers).
	public static function getActorContexts() : array {
		return ['app', 'automation', 'role', 'group', 'worker', 'workflow'];
	}

	public static function isSameActor($a, $b) {
		if(!($a = CerberusContexts::polymorphActorToDictionary($a)))
			return false;

		if(!($b = CerberusContexts::polymorphActorToDictionary($b)))
			return false;

		return ($a->_context == $b->_context && $a->id == $b->id);
	}
	
	public static function isSameContext($a, $b) {
		if(!($a = Extension_DevblocksContext::getByAlias($a, false)))
			return false;

		if(!($b = Extension_DevblocksContext::getByAlias($b, false)))
			return false;

		return ($a->id == $b->id);
	}

	public static function allowEverything($models) {
		if(is_array($models)) {
			if(is_numeric(current($models)))
				$models = array_flip($models);

			return array_fill_keys(array_keys($models), true);

		} else {
			return true;
		}
	}

	public static function denyEverything($models) {
		if(is_array($models)) {
			if(is_numeric(current($models)))
				$models = array_flip($models);

			return array_fill_keys(array_keys($models), false);

		} else {
			return false;
		}
	}

	public static function isActorAnAdmin($actor) {
		// Polymorph
		if(!($actor instanceof DevblocksDictionaryDelegate))
			if(!($actor = self::polymorphActorToDictionary($actor)))
				return false;
		
		if(
			// If it's Cerb
			$actor->_context == CerberusContexts::CONTEXT_APPLICATION
			// Of if it's a role
			|| $actor->_context == CerberusContexts::CONTEXT_ROLE
			// Or if it's a superuser
			|| ($actor->_context == CerberusContexts::CONTEXT_WORKER && $actor->is_superuser)
		) {
			return true;
		}
		return false;
	}

	public static function isOwnableBy($owner_context, $owner_context_id, $actor) {
		if(false == ($actor = CerberusContexts::polymorphActorToDictionary($actor)))
			return false;

		// Admins can do whatever they want
		if(CerberusContexts::isActorAnAdmin($actor))
			return true;

		// Workers can own records, even though they can't write themselves
		if(
			$owner_context == CerberusContexts::CONTEXT_WORKER
			&& $actor->_context == CerberusContexts::CONTEXT_WORKER
			&& $actor->id == $owner_context_id
		) return true;
		
		// Workers can set roles when they're a role editor
		if($owner_context == CerberusContexts::CONTEXT_ROLE && $actor->_context == CerberusContexts::CONTEXT_WORKER) {
			$role_editors = DAO_WorkerRole::getEditableBy($actor->id);
			if(array_key_exists($owner_context_id, $role_editors))
				return true;
		}
		
		return self::isWriteableByActor($owner_context, $owner_context_id, $actor);
	}

	public static function polymorphModelsToDictionaries($models, $context) {
		// Normalize objects/primatives into an array
		if(!is_array($models)) {
			if($models instanceof DevblocksDictionaryDelegate) {
				$models = [$models->id => $models];
			} elseif(is_numeric($models)) {
				$models = [$models => $models];
			} else if(is_object($models) && DevblocksPlatform::strStartsWith(get_class($models), 'Model_')) {
				$models = [$models->id => $models];
			}
		}

		if(is_array($models) && current($models) instanceof DevblocksDictionaryDelegate) {
			return $models;

		} elseif(is_array($models) && is_numeric(current($models))) {
			$models = CerberusContexts::getModels($context, $models);
			$dicts = DevblocksDictionaryDelegate::getDictionariesFromModels($models, $context);
			return $dicts;

		} elseif(is_array($models) && is_object(current($models)) && DevblocksPlatform::strStartsWith(get_class(current($models)), 'Model_')) {
			$dicts = DevblocksDictionaryDelegate::getDictionariesFromModels($models, $context);
			return $dicts;
		}

		return null;
	}

	public static function polymorphActorToDictionary($actor, $undelegate_bots=true) {
		if(null == ($actor = self::_polymorphActorToDictionary($actor)))
			return null;

		// If the actor is a bot, delegate to its owner
		if($undelegate_bots && $actor->_context == CerberusContexts::CONTEXT_BOT) {
			$owner_dict = $actor->extract('owner_');

			if(false == ($actor = CerberusContexts::polymorphActorToDictionary($owner_dict, false)))
				return null;
		}

		return $actor;
	}

	public static function _polymorphActorToDictionary($actor) {
		if(is_array($actor)) {
			if(isset($actor['context']) && isset($actor['context_id'])) {
				$context = $actor['context'];
				$context_id = $actor['context_id'];

			} else if(2 == count($actor)) {
				list($context, $context_id) = array_pad(array_values($actor), 2, null);

			} else {
				return false;
			}
			
			if(false == ($context_ext = Extension_DevblocksContext::getByAlias($context, true)))
				return false;

			switch($context_ext->id) {
				case CerberusContexts::CONTEXT_APPLICATION:
				case CerberusContexts::CONTEXT_ADDRESS:
				case CerberusContexts::CONTEXT_CONTACT:
				case CerberusContexts::CONTEXT_GROUP:
				case CerberusContexts::CONTEXT_ORG:
				case CerberusContexts::CONTEXT_ROLE:
				case CerberusContexts::CONTEXT_BOT:
				case CerberusContexts::CONTEXT_WORKER:
					$dicts = DevblocksDictionaryDelegate::getDictionariesFromModels([$context_id => $context_id], $context_ext->id);

					if(isset($dicts[$context_id])) {
						return $dicts[$context_id];
					} else {
						return false;
					}
					break;
			}

		} else if ($actor instanceof DevblocksDictionaryDelegate) {
			switch($actor->_context) {
				case CerberusContexts::CONTEXT_APPLICATION:
				case CerberusContexts::CONTEXT_ADDRESS:
				case CerberusContexts::CONTEXT_CONTACT:
				case CerberusContexts::CONTEXT_GROUP:
				case CerberusContexts::CONTEXT_ORG:
				case CerberusContexts::CONTEXT_ROLE:
				case CerberusContexts::CONTEXT_BOT:
				case CerberusContexts::CONTEXT_WORKER:
					return $actor;
					break;
			}

		} else if(is_object($actor)) {
			$context = null;

			switch(get_class($actor)) {
				case 'Model_Application':
					$context = CerberusContexts::CONTEXT_APPLICATION;
					break;

				case 'Model_Address':
					$context = CerberusContexts::CONTEXT_ADDRESS;
					break;

				case 'Model_Contact':
					$context = CerberusContexts::CONTEXT_CONTACT;
					break;

				case 'Model_Group':
					$context = CerberusContexts::CONTEXT_GROUP;
					break;

				case 'Model_ContactOrg':
					$context = CerberusContexts::CONTEXT_ORG;
					break;

				case 'Model_WorkerRole':
					$context = CerberusContexts::CONTEXT_ROLE;
					break;

				case 'Model_Bot':
					$context = CerberusContexts::CONTEXT_BOT;
					break;

				case 'Model_Worker':
					$context = CerberusContexts::CONTEXT_WORKER;
					break;
			}

			if($context) {
				$dicts = DevblocksDictionaryDelegate::getDictionariesFromModels([$actor->id => $actor], $context);

				if(isset($dicts[$actor->id]))
					return $dicts[$actor->id];
			}

		}

		return null;
	}

	public static function isReadableByActor($context, $models, $actor) {
		if(false == ($context_ext = Extension_DevblocksContext::getByAlias($context, true)))
			return self::denyEverything($models);
		
		return $context_ext::isReadableByActor($models, $actor);
	}

	/**
	 * Remove record references (`_context`/`id` or `<prefix>__context`/`<prefix>_id`)
	 * that the actor can't read from dictionary values, so they can't be lazy-loaded.
	 * Use on placeholder values supplied by a worker (e.g. simulators).
	 */
	public static function filterDictionaryRecordsByActorReadable(array $values, $actor) : array {
		if(($actor_dict = CerberusContexts::polymorphActorToDictionary($actor)) && CerberusContexts::isActorAnAdmin($actor_dict))
			return $values;

		foreach(array_keys($values) as $key) {
			if(!is_string($key))
				continue;

			if('_context' === $key) {
				$id_key = 'id';
			} else if(DevblocksPlatform::strEndsWith($key, '__context')) {
				$id_key = substr($key, 0, -strlen('__context')) . '_id';
			} else {
				continue;
			}

			$context = $values[$key];
			$id = $values[$id_key] ?? null;

			if(
				!is_string($context)
				|| !is_numeric($id)
				|| !$id
				|| !self::isReadableByActor($context, intval($id), $actor)
			) {
				unset($values[$key]);
				unset($values[$id_key]);
			}
		}

		return $values;
	}

	public static function isWriteableByActor($context, $models, $actor) {
		if(false == ($context_ext = Extension_DevblocksContext::getByAlias($context, true)))
			return self::denyEverything($models);

		return $context_ext::isWriteableByActor($models, $actor);
	}
	
	public static function isDeletableByActor($context, $models, $actor) {
		if(false == ($context_ext = Extension_DevblocksContext::getByAlias($context, true)))
			return self::denyEverything($models);
		
		if(method_exists(get_class($context_ext), 'isDeletableByActor')) {
			return $context_ext::isDeletableByActor($models, $actor);
		} else {
			// Default to deletable by write access
			return $context_ext::isWriteableByActor($models, $actor);
		}
	}

	public static function isReadableByDelegateOwner($actor, $context, $models, $owner_key_prefix='owner_', $ignore_admins=false, $allow_unassigned=false) {
		if(!($actor = CerberusContexts::polymorphActorToDictionary($actor)))
			return CerberusContexts::denyEverything($models);

		// Admins can do whatever they want
		if(!$ignore_admins && CerberusContexts::isActorAnAdmin($actor))
			return CerberusContexts::allowEverything($models);

		if(!($dicts = CerberusContexts::polymorphModelsToDictionaries($models, $context)))
			return CerberusContexts::denyEverything($models);

		$results = [];

		$owner_key_context = $owner_key_prefix . '_context';
		$owner_key_id = $owner_key_prefix . 'id';
		
		DevblocksDictionaryDelegate::bulkLazyLoad($dicts, $owner_key_prefix);

		foreach($dicts as $id => $dict) {
			$is_readable = false;

			switch($dict->$owner_key_context) {
				case '':
					$is_readable = $allow_unassigned;
					break;
				
				// Everyone can read app-owned records
				case CerberusContexts::CONTEXT_APPLICATION:
				case CerberusContexts::CONTEXT_WORKFLOW:
					$is_readable = true;
					break;

				// Role members can read role-owned records
				case CerberusContexts::CONTEXT_ROLE:
					// Is the actor the same role?
					if($actor->_context == CerberusContexts::CONTEXT_ROLE && $actor->id == $dict->$owner_key_id) {
						$is_readable = true;
						break;
					}

					// Can we read role content?
					if($actor->_context == CerberusContexts::CONTEXT_WORKER) {
						$roles = DAO_WorkerRole::getReadableBy($actor->id);
						$is_readable = isset($roles[$dict->$owner_key_id]);
						break;
					}
					break;

				// Members can read group-owned records, or everyone if a public group
				case CerberusContexts::CONTEXT_GROUP:
					// Is the actor the same group?
					if($actor->_context == CerberusContexts::CONTEXT_GROUP && $actor->id == $dict->$owner_key_id) {
						$is_readable = true;
						break;
					}

					// Is it a public group?
					$owner_key_is_private = $owner_key_prefix . 'is_private';
					if(!$dict->$owner_key_is_private) {
						$is_readable = true;
						break;
					}

					// Are we a member of the group?
					$members = DAO_Group::getGroupMembers($dict->$owner_key_id);
					if($actor->_context == CerberusContexts::CONTEXT_WORKER && isset($members[$actor->id])) {
						$is_readable = true;
						break;
					}
					break;

				// Only the same worker can view a worker owned record
				case CerberusContexts::CONTEXT_WORKER:
					$is_readable = ($actor->_context == CerberusContexts::CONTEXT_WORKER && $actor->id == $dict->$owner_key_id);
					break;
			}

			$results[$id] = $is_readable;
		}

		if(is_array($models)) {
			return $results;

		} else {
			return array_shift($results);
		}
	}

	public static function isWriteableByDelegateOwner($actor, $context, $models, $owner_key_prefix='owner_', $ignore_admins=false, $allow_unassigned=false) {
		if(!($actor instanceof DevblocksDictionaryDelegate))
			if(!($actor = CerberusContexts::polymorphActorToDictionary($actor)))
				return CerberusContexts::denyEverything($models);

		// Admins can do whatever they want
		if(!$ignore_admins && CerberusContexts::isActorAnAdmin($actor))
			return CerberusContexts::allowEverything($models);
		
		if(!($dicts = CerberusContexts::polymorphModelsToDictionaries($models, $context)))
			return CerberusContexts::denyEverything($models);

		DevblocksDictionaryDelegate::bulkLazyLoad($dicts, $owner_key_prefix);

		$results = [];

		$owner_key_context = $owner_key_prefix . '_context';
		$owner_key_id = $owner_key_prefix . 'id';

		foreach($dicts as $id => $dict) {
			$is_writeable = false;

			switch($dict->$owner_key_context) {
				case '':
					$is_writeable = $allow_unassigned;
					break;
				
				// Role owners can modify role-owned records
				case CerberusContexts::CONTEXT_ROLE:
					// Is the actor the same role?
					if($actor->_context == CerberusContexts::CONTEXT_ROLE && $actor->id == $dict->$owner_key_id) {
						$is_writeable = true;
						break;
					}
					
					// Are we an owner of the role?
					if($actor->_context == CerberusContexts::CONTEXT_WORKER) {
						$roles = DAO_WorkerRole::getEditableBy($actor->id);
						
						if(array_key_exists($dict->$owner_key_id, $roles)) {
							$is_writeable = true;
							break;
						}
					}
					break;
					
				// Managers can modify group-owned records
				case CerberusContexts::CONTEXT_GROUP:
					// Is the actor the same group?
					if($actor->_context == CerberusContexts::CONTEXT_GROUP && $actor->id == $dict->$owner_key_id) {
						$is_writeable = true;
						break;
					}

					// Are we a manager of the group?
					$members = DAO_Group::getGroupMembers($dict->$owner_key_id);
					if($actor->_context == CerberusContexts::CONTEXT_WORKER && isset($members[$actor->id]) && $members[$actor->id]->is_manager) {
						$is_writeable = true;
						break;
					}
					break;

				// Only the same worker can modify a worker owned record
				case CerberusContexts::CONTEXT_WORKER:
					$is_writeable = ($actor->_context == CerberusContexts::CONTEXT_WORKER && $actor->id == $dict->$owner_key_id);
					break;
			}

			$results[$id] = $is_writeable;
		}

		if(is_array($models)) {
			return $results;

		} else {
			return array_shift($results);
		}
	}

	private static int $_group_acl_trusted_author_depth = 0;
	private static int $_group_acl_bypass_depth = 0;
	private static array $_group_acl_actor_scopes = [];
	
	/**
	 * Run with the group ACL of an actor (e.g. a bot, as its owner), in addition to the active worker's.
	 * Worklists, stats and data queries inside the callback only see groups the actor can read.
	 */
	public static function runWithGroupAclActor($actor, callable $fn) {
		self::$_group_acl_actor_scopes[] = [
			'actor' => $actor,
			'group_ids' => self::_getGroupIdsReadableByActor($actor),
		];
		
		try {
			return $fn();
		} finally {
			array_pop(self::$_group_acl_actor_scopes);
		}
	}
	
	/**
	 * The actor from the innermost runWithGroupAclActor() scope, if any.
	 */
	public static function getGroupAclActor() : mixed {
		if(!self::$_group_acl_actor_scopes)
			return null;
		
		return end(self::$_group_acl_actor_scopes)['actor'];
	}
	
	/**
	 * Group IDs whose tickets the actor can read, or null when unrestricted.
	 * Mirrors Context_Ticket::isReadableByActor().
	 */
	private static function _getGroupIdsReadableByActor($actor) : ?array {
		if(!($actor = self::polymorphActorToDictionary($actor)))
			return [];
		
		if(self::isActorAnAdmin($actor))
			return null;
		
		$rosters = DAO_Group::getRosters();
		
		return array_keys(array_filter(
			DAO_Group::getAll(),
			fn($group) => !$group->is_private || match($actor->_context) {
				CerberusContexts::CONTEXT_GROUP => $group->id == $actor->id,
				CerberusContexts::CONTEXT_WORKER => array_key_exists($actor->id, $rosters[$group->id] ?? []),
				default => false,
			}
		));
	}
	
	/**
	 * Render a widget as its author. When the author is privileged (an admin, or admin-only
	 * widgets like profile/card widgets), the data queries and stats it runs aren't limited to
	 * the viewer's groups. Worklist rows are still filtered for the viewer.
	 *
	 * Keep the returned guard in a local variable; the scope ends when it's released.
	 */
	public static function enterWidgetAuthorScope(bool $is_trusted_author) : object {
		if($is_trusted_author)
			self::$_group_acl_trusted_author_depth++;
		
		return new class($is_trusted_author) {
			function __construct(private bool $is_active) {}
			
			function __destruct() {
				if($this->is_active)
					CerberusContexts::_exitWidgetAuthorScope();
			}
		};
	}
	
	/**
	 * @internal Only for enterWidgetAuthorScope()'s guard
	 */
	public static function _exitWidgetAuthorScope() : void {
		self::$_group_acl_trusted_author_depth = max(0, self::$_group_acl_trusted_author_depth - 1);
	}
	
	/**
	 * Run a data query or widget stats fetch. Inside a trusted author's widget, the group ACL
	 * is lifted for the duration; otherwise it applies to the active worker as usual.
	 */
	public static function runStatsWithAuthorAcl(callable $fn) {
		if(!self::$_group_acl_trusted_author_depth)
			return $fn();
		
		self::$_group_acl_bypass_depth++;
		
		try {
			return $fn();
		} finally {
			self::$_group_acl_bypass_depth--;
		}
	}
	
	public static function isGroupAclBypassed() : bool {
		return self::$_group_acl_bypass_depth > 0;
	}
	
	/**
	 * A cache key component for results that depend on the group ACL, so cached data query
	 * results are never shared between workers who can see different groups.
	 */
	public static function getGroupAclCacheScope() : string {
		// Key on the viewer's real groups even inside a trusted author's widget, since rows
		// (e.g. `worklist.records`) are still filtered per viewer. Mark bypassed results too,
		// so unfiltered stats are never served to the same query outside a trusted widget.
		$bypass_depth = self::$_group_acl_bypass_depth;
		self::$_group_acl_bypass_depth = 0;
		
		try {
			$param = self::getGroupAclParamForWorker(CerberusContexts::CONTEXT_TICKET, CerberusApplication::getActiveWorker());
		} finally {
			self::$_group_acl_bypass_depth = $bypass_depth;
		}
		
		$prefix = $bypass_depth ? 'author:' : '';
		
		if(!$param)
			return $prefix . 'all';
		
		$group_ids = DevblocksPlatform::sanitizeArray($param->value, 'int');
		sort($group_ids);
		
		return $prefix . 'groups:' . sha1(implode(',', $group_ids));
	}
	
	/**
	 * A search criteria limiting group-scoped records (tickets, messages) to groups the worker
	 * can read. Mirrors Context_Ticket::isReadableByActor(): public groups, or private groups
	 * the worker belongs to. Returns null when no restriction applies.
	 */
	public static function getGroupAclParamForWorker(string $context, ?Model_Worker $worker) : ?DevblocksSearchCriteria {
		if(self::isGroupAclBypassed())
			return null;
		
		$field_key = match($context) {
			CerberusContexts::CONTEXT_TICKET => SearchFields_Ticket::TICKET_GROUP_ID,
			CerberusContexts::CONTEXT_MESSAGE => SearchFields_Message::TICKET_GROUP_ID,
			default => null,
		};
		
		if(!$field_key)
			return null;
		
		// null is unrestricted
		$group_ids = null;
		
		if($worker && !$worker->is_superuser) {
			$memberships = $worker->getMemberships();
			
			$group_ids = array_keys(array_filter(
				DAO_Group::getAll(),
				fn($group) => !$group->is_private || array_key_exists($group->id, $memberships)
			));
		}
		
		// Also limit to the scoped actor (e.g. a bot's owner)
		if(self::$_group_acl_actor_scopes && null !== ($scope_group_ids = end(self::$_group_acl_actor_scopes)['group_ids'])) {
			$group_ids = is_null($group_ids)
				? $scope_group_ids
				: array_values(array_intersect($group_ids, $scope_group_ids))
				;
		}
		
		if(is_null($group_ids))
			return null;
		
		return new DevblocksSearchCriteria(
			$field_key,
			DevblocksSearchCriteria::OPER_IN,
			$group_ids ?: [0]
		);
	}
	
	private static int $_owner_acl_bypass_depth = 0;
	private static int $_owner_acl_uses = 0;
	
	/**
	 * Run without the owner ACL on worklists. Only for callers that apply their own permissions: automations,
	 * or upserts that must find an existing record before checking if the actor can modify it.
	 */
	public static function runWithoutOwnerAcl(callable $fn) {
		self::$_owner_acl_bypass_depth++;
		
		try {
			return $fn();
		} finally {
			self::$_owner_acl_bypass_depth--;
		}
	}
	
	/**
	 * A counter that increases each time results depend on the viewer's owner ACL. Compare it before and after
	 * running a query to know if its results can be shared between workers.
	 */
	public static function getOwnerAclUses() : int {
		return self::$_owner_acl_uses;
	}
	
	public static function markOwnerAclUsed() : void {
		self::$_owner_acl_uses++;
	}
	
	/**
	 * A search criteria hiding admin-only records from everyone else. Returns null when no restriction applies.
	 */
	public static function getAdminAclParam() : ?DevblocksSearchCriteria {
		if(self::$_owner_acl_bypass_depth || self::isGroupAclBypassed())
			return null;
		
		// Even when the viewer is unrestricted, their results can't be shared with other workers
		self::markOwnerAclUsed();
		
		// A scoped actor (e.g. a bot's owner), or the active worker
		if(!($actor = self::getGroupAclActor() ?? CerberusApplication::getActiveWorker()))
			return null;
		
		if(($actor = self::polymorphActorToDictionary($actor)) && self::isActorAnAdmin($actor))
			return null;
		
		// Nothing is readable
		return new DevblocksSearchCriteria(
			DevblocksSearchField::VIRTUAL_OWNER_ACL,
			DevblocksSearchCriteria::OPER_IN,
			[]
		);
	}
	
	/**
	 * A search criteria limiting owner-scoped records to those the active worker can read.
	 * Mirrors isReadableByDelegateOwner(). Returns null when no restriction applies.
	 */
	public static function getOwnerAclParam(bool $allow_unassigned=false) : ?DevblocksSearchCriteria {
		if(self::$_owner_acl_bypass_depth || self::isGroupAclBypassed())
			return null;
		
		// Even when the viewer is unrestricted, their results can't be shared with other workers
		self::markOwnerAclUsed();
		
		// A scoped actor (e.g. a bot's owner), or the active worker
		if(!($actor = self::getGroupAclActor() ?? CerberusApplication::getActiveWorker()))
			return null;
		
		// Everyone can read records owned by the app or a workflow
		$owners = [
			CerberusContexts::CONTEXT_APPLICATION => null,
			CerberusContexts::CONTEXT_WORKFLOW => null,
		];
		
		if($allow_unassigned)
			$owners[''] = null;
		
		if(($actor = self::polymorphActorToDictionary($actor))) {
			// Groups are null when unrestricted
			if(null === ($group_ids = self::_getGroupIdsReadableByActor($actor)))
				return null;
			
			$owners[CerberusContexts::CONTEXT_GROUP] = $group_ids;
			
			if($actor->_context == CerberusContexts::CONTEXT_WORKER) {
				$owners[CerberusContexts::CONTEXT_WORKER] = [$actor->id];
				$owners[CerberusContexts::CONTEXT_ROLE] = array_keys(DAO_WorkerRole::getReadableBy($actor->id));
			}
		}
		
		return new DevblocksSearchCriteria(
			DevblocksSearchField::VIRTUAL_OWNER_ACL,
			DevblocksSearchCriteria::OPER_IN,
			$owners
		);
	}
	
	public static function filterModelsByActorReadable($context_class, $models, $actor) {
		return array_intersect_key($models, array_flip(array_keys($context_class::isReadableByActor($models, $actor), true)));
	}

	public static function filterModelsByActorWriteable($context_class, $models, $actor) {
		return array_intersect_key($models, array_flip(array_keys($context_class::isWriteableByActor($models, $actor), true)));
	}

	// [TODO] This could also cache for request until new links are set involving the source/target
	public static function getWatchers($context, $context_id, $as_contexts=false) {
		$links = DAO_ContextLink::getContextLinks($context, $context_id, CerberusContexts::CONTEXT_WORKER);

		if(empty($links) || !isset($links[$context_id]))
			return [];

		$watcher_ids = array_keys($links[$context_id]);

		$workers = [];

		// Does the caller want the watchers as context objects?
		if($as_contexts) {
			if(is_array($watcher_ids))
			foreach($watcher_ids as $watcher_id) {
				$null_labels = [];
				$watcher_values = [];

				CerberusContexts::getContext(CerberusContexts::CONTEXT_WORKER, $watcher_id, $null_labels, $watcher_values, null, true);

				$workers[$watcher_id] = new DevblocksDictionaryDelegate($watcher_values);
			}

		// Or as Model_* objects?
		} else {
			if(is_array($watcher_ids))
			foreach($watcher_ids as $watcher_id)
				$workers[$watcher_id] = DAO_Worker::get($watcher_id);
		}

		return $workers;
	}

	// [TODO] Are these the only methods that set watcher links?
	public static function addWatchers($context, $context_id, $worker_ids) {
		$workers = DAO_Worker::getAll();

		if(!is_array($worker_ids))
			$worker_ids = array($worker_ids);

		foreach($worker_ids as $worker_id) {
			if(null != ($worker = @$workers[$worker_id]) && $worker instanceof Model_Worker && !$worker->is_disabled) {
				DAO_ContextLink::setLink($context, $context_id, CerberusContexts::CONTEXT_WORKER, $worker_id);
			}
		}
	}

	// [TODO] Are these the only methods that set watcher links?
	public static function removeWatchers($context, $context_id, $worker_ids) {
		if(!is_array($worker_ids))
			$worker_ids = array($worker_ids);

		foreach($worker_ids as $worker_id)
			DAO_ContextLink::deleteLink($context, $context_id, CerberusContexts::CONTEXT_WORKER, $worker_id);
	}

	public static function formatActivityLogEntry(Model_ContextActivityLogEntry $log_entry, $format=null, $scrub_tokens=[], $personalize=false) : string {
		$tpl_builder = DevblocksPlatform::services()->templateBuilder();
		$url_writer = DevblocksPlatform::services()->url();
		$translate = DevblocksPlatform::getTranslationService();
		
		if(!array_key_exists('message', $log_entry->entry)) {
			$activity_points = DevblocksPlatform::getActivityPointRegistry();
			$log_entry->entry['message'] = $activity_points[$log_entry->activity_point]['params']['string_key'] ?? '';
		}
		
		// Fix Cerb actor
		if(($log_entry->entry['variables']['actor'] ?? '') == 'Cerb')
			unset($log_entry->entry['urls']['actor']);
		
		// Load the translated version of the message
		$log_entry->entry['message'] = $translate->_($log_entry->entry['message']);

		// Scrub desired tokens

		if(is_array($scrub_tokens) && !empty($scrub_tokens)) {
			foreach($scrub_tokens as $token) {
				// Scrub tokens and only preserve trailing whitespace
				$log_entry->entry['message'] = preg_replace('#\s*\{\{'.$token.'\}\}(\s*)#', '\1', $log_entry->entry['message']);
			}
		}

		// Variables

		$vars = $log_entry->entry['variables'] ?? null;

		// Do we need to translate any token variables/urls?
		$matches = null;
		if(preg_match_all('#\{\{\'(.*?)\'.*?\}\}#', $log_entry->entry['message'], $matches)) {
			foreach(array_keys($matches[0]) as $idx) {
				$new_key = uniqid('var_');
				$log_entry->entry['message'] = str_replace($matches[$idx], sprintf('{{%s}}', $new_key), $log_entry->entry['message']);

				if(isset($vars[$matches[1][$idx]])) {
					$vars[$new_key] = $vars[$matches[1][$idx]];
					unset($vars[$matches[1][$idx]]);
				} else {
					$vars[$new_key] = DevblocksPlatform::translate($matches[1][$idx]);
				}

				if(isset($log_entry->entry['urls'][$matches[1][$idx]])) {
					$log_entry->entry['urls'][$new_key] = $log_entry->entry['urls'][$matches[1][$idx]];
					unset($log_entry->entry['urls'][$matches[1][$idx]]);
				}
			}
		}

		// Personalize variables
		if($personalize && is_array($vars)) {
			if(isset($vars['actor'])) {
				$active_worker = CerberusApplication::getActiveWorker();
				$actor_name = $vars['actor'];
				$actor_self_target = 'themselves';

				// Replace actor with 'You'
				if($active_worker) {
					if($vars['actor'] == $active_worker->getName()) {
						$actor_name = 'You';
						$actor_self_target = 'yourself';
					}
				}

				// Handle the actor doing things to 'themselves'
				foreach($vars as $k => $v) {
					if($k == 'actor')
						continue;

					if($v == $vars['actor'])
						$vars[$k] = $actor_self_target;
					elseif($active_worker && $v == $active_worker->getName())
						$vars[$k] = 'you';
				}

				$vars['actor'] = $actor_name;
			}
		}

		switch($format) {
			case 'html':
				// HTML formatting and incorporating URLs (escaped, since entries can store arbitrary URLs)
				if(is_array($vars))
				foreach($vars as $k => $v) {
					$vars[$k] = DevblocksPlatform::strEscapeHtml($v);
				}

				if(isset($log_entry->entry['urls']))
				foreach($log_entry->entry['urls'] as $token => $url) {
					if(DevblocksPlatform::strStartsWith(strtolower($url), ['cerb:','ctx://'])) {
						$url = self::getUrlFromContextUrl($url);
						if(array_key_exists($token, $vars)) {
							$vars[$token] = '<a href="'.DevblocksPlatform::strEscapeHtml($url).'" class="subject">'.$vars[$token].'</a>';
						}
					} else if(str_starts_with(strtolower($url), 'http')) {
						if(array_key_exists($token, $vars)) {
							$vars[$token] = '<a href="'.DevblocksPlatform::strEscapeHtml($url).'" target="_blank" rel="noopener" class="subject">'.$vars[$token].'</a>';
						}
					} else {
						$url = $url_writer->writeNoProxy($url, true);
						if(array_key_exists($token, $vars)) {
							$vars[$token] = '<a href="'.DevblocksPlatform::strEscapeHtml($url).'" class="subject">'.$vars[$token].'</a>';
						}
					}
				}
				break;

			case 'html-cards':
				// HTML formatting and incorporating URLs (escaped, since entries can store arbitrary URLs)
				if(is_array($vars))
				foreach($vars as $k => $v) {
					$vars[$k] = DevblocksPlatform::strEscapeHtml($v);
				}

				if(isset($log_entry->entry['urls']))
				foreach($log_entry->entry['urls'] as $token => $url) {
					if(($uri_proto = DevblocksPlatform::strStartsWith($url, ['cerb:','ctx://']))) {
						if($uri_proto == 'cerb:' && ($uri_parts = DevblocksPlatform::services()->ui()->parseURI($url)))
							$url = 'ctx://' . $uri_parts['context'] . ':' . $uri_parts['context_id'];
						
						if(($parts = self::parseContextUrl($url))) {
							$vars[$token] = sprintf('<a class="cerb-peek-trigger subject" data-context="%s" data-context-id="%d" data-profile-url="%s">%s</a>',
								DevblocksPlatform::strEscapeHtml($parts['context']),
								$parts['id'],
								DevblocksPlatform::strEscapeHtml($parts['url']),
								$vars[$token]
							);
						}
					} elseif(0 == strcasecmp('http',substr($url,0,4))) {
						$vars[$token] = '<a href="'.DevblocksPlatform::strEscapeHtml($url).'" target="_blank" rel="noopener" class="subject">'.$vars[$token].'</a>';
					} else {
						$url = $url_writer->writeNoProxy($url, true);
						$vars[$token] = '<a href="'.DevblocksPlatform::strEscapeHtml($url).'" class="subject">'.$vars[$token].'</a>';
					}
				}
				break;

			case 'markdown':
				if(isset($log_entry->entry['urls']))
				foreach($log_entry->entry['urls'] as $token => $url) {
					if(($uri_proto = DevblocksPlatform::strStartsWith(strtolower($url), ['cerb:','ctx://']))) {
						if($uri_proto == 'cerb:' && ($uri_parts = DevblocksPlatform::services()->ui()->parseURI($url)))
							$url = 'ctx://' . $uri_parts['context'] . ':' . $uri_parts['context_id'];
						
						$url = self::getUrlFromContextUrl($url);
						$vars[$token] = '['.$vars[$token].']('.$url.')';
					} elseif(str_starts_with(strtolower($url), 'http')) {
						$vars[$token] = '['.$vars[$token].']('.$url.')';
					} else {
						$url = $url_writer->writeNoProxy($url, true);
						$vars[$token] = '['.$vars[$token].']('.$url.')';
					}
				}
				break;

			case 'email':
				$url = $log_entry->entry['urls']['target'] ?? current($log_entry->entry['urls'] ?? []) ?? null;

				if(empty($url))
					break;

				if(DevblocksPlatform::strStartsWith(strtolower($url), ['cerb:','ctx://'])) {
					$url = self::getUrlFromContextUrl($url);
					$log_entry->entry['message'] .= ' <' . $url . '>';
				} elseif(0 == strcasecmp('http',substr($url,0,4))) {
					$log_entry->entry['message'] .= ' <' . $url . '>';
				} else {
					$url = $url_writer->writeNoProxy($url, true);
					$log_entry->entry['message'] .= ' <' . $url . '>';
				}
				break;
		}

		if(!is_array($vars))
			$vars = [];
		
		if(in_array($format, ['html', 'html-cards']))
			return self::buildActivityLogHtml($log_entry->entry['message'], $vars);
		
		return $tpl_builder->build($log_entry->entry['message'], $vars);
	}

	/**
	 * Build an activity log message as HTML. The message is text: it's built with markers in place
	 * of the variables (which are already HTML), escaped, and only then are the variables put back.
	 */
	static function buildActivityLogHtml(string $message, array $vars) : string {
		$tpl_builder = DevblocksPlatform::services()->templateBuilder();
		
		$marker_prefix = 'cerbvar' . bin2hex(random_bytes(8)) . 'x';
		$markers = [];
		$marker_vars = [];
		$marker_idx = 0;
		
		foreach($vars as $k => $v) {
			$marker = $marker_prefix . $marker_idx++ . 'x';
			$markers[$marker] = is_scalar($v) ? strval($v) : '';
			$marker_vars[$k] = $marker;
		}
		
		$output = $tpl_builder->build($message, $marker_vars);
		
		if(!is_string($output))
			return '';
		
		return strtr(DevblocksPlatform::strEscapeHtml($output), $markers);
	}
	
	static function parseContextUrl($url) {
		// Handle the cerb:type:id format
		if(
			DevblocksPlatform::strStartsWith($url, 'cerb:')
			&& ($uri_parts = DevblocksPlatform::services()->ui()->parseURI($url))
		) {
			$url = 'ctx://' . $uri_parts['context'] . ':' . $uri_parts['context_id'];
		}
		
		if(!DevblocksPlatform::strStartsWith($url, 'ctx://'))
			return false;

		$context_parts = explode('/', substr($url,6));
		$context_pair = explode(':', $context_parts[0], 2);

		if(count($context_pair) != 2)
			return false;

		$context = $context_pair[0];
		$context_id = $context_pair[1];

		if(null == ($context_ext = Extension_DevblocksContext::getByAlias($context, true)))
			return false;

		$context = $context_ext->id;
		
		if($context == CerberusContexts::CONTEXT_TICKET && !is_numeric($context_id))
			$context_id = DAO_Ticket::getTicketIdByMask($context_id);

		$url = null;

		if($context_ext instanceof IDevblocksContextProfile) {
			$url = $context_ext->profileGetUrl($context_id);

		} else {
			$meta = $context_ext->getMeta($context_id);

			if(is_array($meta) && isset($meta['permalink']))
				$url = $meta['permalink'];
		}

		return [
			'context' => $context,
			'id' => $context_id,
			'url' => $url,
		];
	}

	static function getUrlFromContextUrl($url) {
		if (!($url_parts = self::parseContextUrl($url)))
			return false;

		return $url_parts['url'] ?? false;
	}

	public static function pushActivityDefaultActor($context=null, $context_id=null) {
		if(empty($context) || is_null($context_id)) {
			self::$_default_actor_context = null;
			self::$_default_actor_context_id = null;
		} else {
			self::$_default_actor_context = $context;
			self::$_default_actor_context_id = $context_id;
			self::$_default_actor_stack[] = array($context, $context_id);
		}
	}

	public static function popActivityDefaultActor() {
		array_pop(self::$_default_actor_stack);

		self::$_default_actor_context = null;
		self::$_default_actor_context_id = null;

		if(!empty(self::$_default_actor_stack)) {
			$context_pair = end(self::$_default_actor_stack);

			if(is_array($context_pair) && 2 == count($context_pair)) {
				self::$_default_actor_context = $context_pair[0];
				self::$_default_actor_context_id = $context_pair[1];
			}
		}
	}

	public static function getCurrentActor($actor_context=null, $actor_context_id=null) {
		// Forced actor
		if(!empty($actor_context)) {
			if(null != ($ctx = Extension_DevblocksContext::getByAlias($actor_context, true))
				&& $ctx instanceof Extension_DevblocksContext) {
				$meta = $ctx->getMeta($actor_context_id);
				$actor_context = $ctx->id;
				$actor_name = $meta['name'];
				$actor_url = sprintf("cerb:%s:%d", $ctx->manifest->params['alias'] ?? $ctx->id, $actor_context_id);

			} else {
				$actor_context = null;
				$actor_context_id = null;
			}
		}

		// Auto-detect the actor
		if(empty($actor_context)) {
			$actor_name = null;
			$actor_context = null;
			$actor_context_id = 0;
			$actor_url = null;

			// See if we're running inside a bot decision tree
			if(
				DevblocksPlatform::isPluginEnabled('cerb.behaviors.legacy')
				&& class_exists('EventListener_Triggers')
				&& ($stack = EventListener_Triggers::getTriggerStack())
				&& EventListener_Triggers::getDepth() > 0
				&& null != ($trigger_id = end($stack))
				&& !empty($trigger_id)
				&& null != ($trigger = DAO_TriggerEvent::get($trigger_id))
				&& ($trigger_va = $trigger->getBot())
			) {
				/* @var $trigger Model_TriggerEvent */

				$actor_name = sprintf("%s [%s]", $trigger_va->name, $trigger->title);
				$actor_context = CerberusContexts::CONTEXT_BOT;
				$actor_context_id = $trigger_va->id;
				$actor_url = sprintf("cerb:bot:%d", $trigger_va->id);

			// Otherwise see if we have an active session
			} else {
				// If we have a default, use it instead of the current session
				if(empty($actor_context) && !empty(self::$_default_actor_context)) {
					$actor_context = self::$_default_actor_context;
					$actor_context_id = self::$_default_actor_context_id;

					if(null != ($ctx = Extension_DevblocksContext::getByAlias($actor_context, true))
						&& $ctx instanceof Extension_DevblocksContext) {
						$meta = $ctx->getMeta($actor_context_id);
						$actor_context = $ctx->id;
						$actor_name = $meta['name'] ?? 'Cerb';
						$actor_url = sprintf("cerb:%s:%d", $ctx->manifest->params['alias'] ?? $ctx->id, $actor_context_id);
					}
				}

				// Try using current session
				if(empty($actor_context) && null != ($active_worker = CerberusApplication::getActiveWorker())) {
					$actor_name = $active_worker->getName();
					$actor_context = CerberusContexts::CONTEXT_WORKER;
					$actor_context_id = $active_worker->id;
					$actor_url = sprintf("cerb:worker:%d", $actor_context_id);
				}

			}
		}

		if(empty($actor_context)) {
			$actor_context = CerberusContexts::CONTEXT_APPLICATION;
			$actor_context_id = 0;
			$actor_name = 'Cerb';
			$actor_url = null;
		}

		return [
			'context' => $actor_context,
			'context_id' => $actor_context_id,
			'name' => $actor_name ?? 'Cerb',
			'url' => $actor_url ?? null,
		];
	}

	public static function logActivity($activity_point, $target_context, $target_context_id, &$entry_array, $actor_context=null, $actor_context_id=null, $also_notify_worker_ids=[], $also_notify_ignore_self=false) {
		$activity_point = strval($activity_point);
		$target_context = strval($target_context);
		$target_context_id = intval($target_context_id);
		
		if(null != ($target_ctx = Extension_DevblocksContext::getByAlias($target_context, true))
			&& $target_ctx instanceof Extension_DevblocksContext) {
				$target_context = $target_ctx->id;
				$target_meta = $target_ctx->getMeta($target_context_id);
		}
		
		$actor = self::getCurrentActor($actor_context, $actor_context_id);
		
		// Activity Log
		$activity_entry_id = DAO_ContextActivityLog::create([
			DAO_ContextActivityLog::ACTIVITY_POINT => $activity_point,
			DAO_ContextActivityLog::CREATED => time(),
			DAO_ContextActivityLog::ACTOR_CONTEXT => $actor['context'],
			DAO_ContextActivityLog::ACTOR_CONTEXT_ID => $actor['context_id'],
			DAO_ContextActivityLog::TARGET_CONTEXT => $target_context,
			DAO_ContextActivityLog::TARGET_CONTEXT_ID => $target_context_id,
			DAO_ContextActivityLog::ENTRY_JSON => $entry_array ? json_encode($entry_array) : '',
		]);

		// Tell target watchers about the activity

		$do_notifications = true;

		// Only fire notifications if supported by the activity options (!no_notifications)

		$activity_points = DevblocksPlatform::getActivityPointRegistry();

		if(isset($activity_points[$activity_point])) {
			$activity_mft = $activity_points[$activity_point];
			if(
				isset($activity_mft['params'])
				&& isset($activity_mft['params']['options'])
				&& in_array('no_notifications', DevblocksPlatform::parseCsvString($activity_mft['params']['options']))
				)
				$do_notifications = false;
		}

		// Send notifications

		if($do_notifications) {
			// We need to generate `actor` and `target` for log events that use them (not stored in log events)
			if($actor && !array_key_exists('actor', $entry_array['variables'] ?? [])) {
				$entry_array['variables']['actor'] = $actor['name'];
				$entry_array['urls']['actor'] = 'cerb:' . $actor['context'] . ':' . $actor['context_id'];
			}
			
			if($target_context && is_array($target_meta ?? null) && !array_key_exists('target', $entry_array['variables'] ?? [])) {
				$entry_array['variables']['target'] = $target_meta['name'] ?? $target_context;
				$entry_array['urls']['target'] = 'cerb:' . $target_context . ':' . $target_context_id;
			}
			
			$watchers = [];

			// Merge in the record owner if defined
			if(($target_meta['owner_id'] ?? null)) {
				$watchers = array_merge(
					$watchers,
					[$target_meta['owner_id']]
				);
			}

			// Merge in watchers of the actor (if not a worker)
			if(CerberusContexts::CONTEXT_WORKER != $actor['context']) {
				$watchers = array_merge(
					$watchers,
					array_keys(CerberusContexts::getWatchers($actor['context'], $actor['context_id']))
				);
			}

			// And watchers of the target (if not a worker)
			if(CerberusContexts::CONTEXT_WORKER != $target_context) {
				$watchers = array_merge(
					$watchers,
					array_keys(CerberusContexts::getWatchers($target_context, $target_context_id))
				);
			}

			// Include the 'also notify' list
			if(!is_array($also_notify_worker_ids))
				$also_notify_worker_ids = [];

			// Merge watchers and the notification list
			$watchers = array_merge(
				$watchers,
				$also_notify_worker_ids
			);

			// And include any worker-based custom fields with the 'send watcher notifications' option
			$target_custom_fields = DAO_CustomField::getByContext($target_context, true);

			if(is_array($target_custom_fields))
			foreach($target_custom_fields as $target_custom_field_id => $target_custom_field) {
				if($target_custom_field->type != Model_CustomField::TYPE_WORKER)
					continue;

				if(!isset($target_custom_field->params['send_notifications']) || empty($target_custom_field->params['send_notifications']))
					continue;

				$values = DAO_CustomFieldValue::getValuesByContextIds($target_context, $target_context_id);

				if(isset($values[$target_context_id]) && isset($values[$target_context_id][$target_custom_field_id]))
					$watchers = array_merge(
						$watchers,
						array($values[$target_context_id][$target_custom_field_id])
					);
			}

			// Remove dupe watchers

			$watcher_ids = array_unique($watchers);

			// Fire off notifications

			if(is_array($watcher_ids)) {
				$workers = DAO_Worker::getAllActive();

				foreach($watcher_ids as $watcher_id) {
					// Skip inactive workers
					if(!isset($workers[$watcher_id]))
						continue;

					// If not inside a VA
					if(
						!class_exists('EventListener_Triggers')
						|| 0 == EventListener_Triggers::getDepth()
					) {
						// Skip a watcher if they are the actor
						if($actor['context'] == CerberusContexts::CONTEXT_WORKER
							&& $actor['context_id'] == $watcher_id) {
								// If they explicitly added themselves to the notify, allow it.
								// Otherwise, don't tell them what they just did.
								if($also_notify_ignore_self || !in_array($watcher_id, $also_notify_worker_ids))
									continue;
						}
					}

					// Does the worker want this kind of notification?
					$dont_notify_on_activities = WorkerPrefs::getDontNotifyOnActivities($watcher_id);
					if(in_array($activity_point, $dont_notify_on_activities))
						continue;

					// If yes, send it
					DAO_Notification::create([
						DAO_Notification::CONTEXT => $target_context,
						DAO_Notification::CONTEXT_ID => $target_context_id,
						DAO_Notification::CREATED_DATE => time(),
						DAO_Notification::IS_READ => 0,
						DAO_Notification::WORKER_ID => $watcher_id,
						DAO_Notification::ACTIVITY_POINT => $activity_point,
						DAO_Notification::ENTRY_JSON => json_encode($entry_array),
					]);
				}
			}
		} // end if($do_notifications)

		return $activity_entry_id;
	}
	
	static function getModel($context, int $id) : object|null {
		$models = self::getModels($context, [$id]);
		
		if(array_key_exists($id, $models))
			return $models[$id];
		
		return null;
	}
	
	static function getModels($context, array $ids, bool $no_cache=false) {
		$context = trim($context);
		$ids = DevblocksPlatform::sanitizeArray($ids, 'int');

		$models = [];

		if(empty($ids))
			return $models;

		if(!($context_ext = Extension_DevblocksContext::getByAlias($context, true)))
			return $models;

		if(!($dao_class = $context_ext->getDaoClass()))
			return $models;
		
		if(
			$no_cache
			&& method_exists($dao_class, 'clearCache')
			&& is_callable($dao_class, 'clearCache')
		) {
			$dao_class::clearCache();
		}

		if(method_exists($dao_class, 'getIds')) {
			$models = $dao_class::getIds($ids);

		} elseif(method_exists($dao_class, 'getWhere')) {
			$models = $dao_class::getWhere(sprintf("id IN (%s)", implode(',', $ids)), null);
		}

		return $models;
	}

	static private bool $_context_checkpoints_enabled = true;
	
	static function isContextCheckpointsEnabled() : bool {
		return self::$_context_checkpoints_enabled;
	}
	
	static function setContextCheckpointsEnabled(bool $enabled) : void {
		self::$_context_checkpoints_enabled = $enabled;
	}
	
	static private array $_context_creations = [];
	
	static function checkpointCreations($context, $ids) {
		if (php_sapi_name() == 'cli')
			return;
		
		if (!DevblocksPlatform::services()->event()->isEnabled())
			return;
		
		if(!self::isContextCheckpointsEnabled())
			return;
		
		if(!is_array($ids)) $ids = [$ids];
		$ids = DevblocksPlatform::sanitizeArray($ids, 'int');
		
		if(empty($ids)) return;
		
		if(!array_key_exists($context, self::$_context_creations))
			self::$_context_creations[$context] = [];
		
		foreach($ids as $id)
			self::$_context_creations[$context][$id] = true;
	}
	
	static private array $_context_deletions = [];
	
	static function checkpointDeletions($context, $ids) {
		if (php_sapi_name() == 'cli')
			return;
		
		if (!DevblocksPlatform::services()->event()->isEnabled())
			return;
		
		if(!self::isContextCheckpointsEnabled())
			return;
		
		if(!is_array($ids))
			$ids = [$ids];
		
		$ids = DevblocksPlatform::sanitizeArray($ids, 'int');
		
		if(!array_key_exists($context, self::$_context_deletions))
			self::$_context_deletions[$context] = [];
		
		foreach($ids as $id)
			self::$_context_deletions[$context][$id] = true;
	}
	
	static private array $_context_initial_checkpoints = [];
	static private array $_context_diff_checkpoints = [];

	static function checkpointChanges($context, $ids, $fields=null) {
		if(php_sapi_name() == 'cli')
			return;
		
		if(!DevblocksPlatform::services()->event()->isEnabled())
			return;
		
		// We need to be able to disable just record.changed and not all events
		if(!self::isContextCheckpointsEnabled())
			return;
		
		if(!is_array($ids)) $ids = [$ids];
		$ids = DevblocksPlatform::sanitizeArray($ids, 'int');
		
		if(empty($ids)) return;

		$actor = CerberusContexts::getCurrentActor();

		if(!array_key_exists($context, self::$_context_initial_checkpoints))
			self::$_context_initial_checkpoints[$context] = [];
		
		if($fields) {
			if(!array_key_exists($context, self::$_context_diff_checkpoints))
				self::$_context_diff_checkpoints[$context] = [];
			
			self::$_context_diff_checkpoints[$context][] = [
				'actor' => $actor,
				'ids' => $ids,
				'fields' => $fields,
			];
		}

		// Cache full model objects the first time we encounter an ID (before persisting any changes)

		$unseen_ids = array_diff($ids, array_keys(self::$_context_initial_checkpoints[$context]));

		if(!empty($unseen_ids)) {
			$models = CerberusContexts::getModels($context, $unseen_ids, no_cache: true);
			$values = DAO_CustomFieldValue::getValuesByContextIds($context, $unseen_ids);

			foreach($models as $model_id => $model) {
				$custom_field_values = $values[$model_id] ?? [];
				
				// `custom_` keys
				$model->custom_fields = $custom_field_values;
				
				// Actor
				$model->_actor = $actor;

				self::$_context_initial_checkpoints[$context][$model_id] =
					DevblocksPlatform::objectToArray($model);
			}
		}
	}
	
	/**
	 * @param string $context
	 * @param int $id
	 * @return bool
	 */
	private static function _wasJustCreated(string $context, int $id) : bool {
		if(!array_key_exists($context, self::$_context_creations))
			return false;
		
		return array_key_exists($id, self::$_context_creations[$context]);
	}

	/**
	 * @param string $context
	 * @param int $id
	 * @return bool
	 */
	private static function _wasJustDeleted(string $context, int $id) : bool {
		if(!array_key_exists($context, self::$_context_deletions))
			return false;
		
		return array_key_exists($id, self::$_context_deletions[$context]);
	}

	static function getCheckpoints($context, $ids) {
		$models = [];

		if(isset(self::$_context_initial_checkpoints[$context]))
		foreach($ids as $id) {
			if(isset(self::$_context_initial_checkpoints[$context][$id]))
				$models[$id] = self::$_context_initial_checkpoints[$context][$id];
		}

		return $models;
	}
	
	static function getCheckpointDiffs($context, $ids) {
		$diffs = [];
		
		if(!array_key_exists($context, self::$_context_diff_checkpoints))
			return [];
		
		foreach(self::$_context_diff_checkpoints[$context] as $diff) {
			if(array_intersect($ids, $diff['ids']))
				$diffs[] = $diff;
		}
		
		return $diffs;
	}

	static function flush() {
		if(empty(self::$_context_initial_checkpoints))
			return;

		$queue_service = DevblocksPlatform::services()->queue();
		$updated_keys = ['updated' => true, 'updated_at' => true, 'updated_date' => true];
		
		foreach(self::$_context_initial_checkpoints as $context => &$old_models) {
			// Do this in batches of 100 to save memory
			$ids = array_keys($old_models);

			foreach(array_chunk($ids, 100) as $context_ids) {
				$new_models = CerberusContexts::getModels($context, $context_ids);

				$values = DAO_CustomFieldValue::getValuesByContextIds($context, $context_ids);
				$event_states = [];

				foreach($context_ids as $context_id) {
					$old_model = $old_models[$context_id];
					
					if(($new_model = $new_models[$context_id] ?? null))
						$new_model->custom_fields = ($values[$context_id] ?? null) ?: [];
					
					$actor = null;

					if(isset($old_model['_actor'])) {
						$actor = $old_model['_actor'];
						unset($old_model['_actor']);
					}
					
					$old_model = DevblocksPlatform::objectToArray($old_model);
					
					if(!$new_model) {
						$delta = [];
						
					} else {
						$new_model = DevblocksPlatform::objectToArray($new_model);
						
						// Only keep changed columns; always ignore updated date
						$delta = array_filter($new_model, function ($v, $k) use ($old_model, $updated_keys) {
							return ($old_model[$k] ?? null) != $v && !array_key_exists($k, $updated_keys);
						}, ARRAY_FILTER_USE_BOTH);
					}
					
					unset($new_model);

					$is_created = self::_wasJustCreated($context, $context_id);
					$is_deleted = self::_wasJustDeleted($context, $context_id);

					// Skip pure bookkeeping updates: not created/deleted, no delta (only updated_at)
					if(
						!$is_created
						&& !$is_deleted
						&& !$delta
					) continue;

					$event_states[] = [
						'context' => $context,
						'context_id' => $context_id,
						'is_created' => $is_created,
						'is_deleted' => $is_deleted,
						'old_model' => $old_model,
						'delta' => $delta,
						'actor' => $actor,
					];
				}
				
				if($event_states) {
					$queue_service->enqueue('cerb.records.changed', $event_states);
				}
			}
		}

		self::$_context_creations = [];
		self::$_context_deletions = [];
		self::$_context_initial_checkpoints = [];
	}
	
	public static function logActivityRecordCreate($context, $record_ids, $record_labels=null) {
		// Polymorph
		if($context instanceof DevblocksExtensionManifest) {
			$context_mft = $context;
			
		} else if ($context instanceof Extension_DevblocksContext) {
			$context_mft = $context->manifest;
			
		} else if (is_string($context)) {
			if(!($context_mft = Extension_DevblocksContext::get($context, false)))
				return false; /** @var $context_mft DevblocksExtensionManifest */
			
		} else {
			return false;
		}
		
		if(is_numeric($record_ids) && !is_array($record_ids))
			$record_ids = [$record_ids];
		
		if(is_string($record_labels)) {
			$record_labels = [$record_labels];
		}
		
		// Lazy load the record labels, if needed
		if($record_ids && !$record_labels) {
			$models = CerberusContexts::getModels($context_mft->id, $record_ids);
			$dicts = DevblocksDictionaryDelegate::getDictionariesFromModels($models, $context_mft->id);
			$record_labels = array_column($dicts, '_label', 'id');
		}
		
		if(count($record_ids) === count($record_labels))
		foreach(array_combine($record_ids, $record_labels) as $record_id => $record_label) {
			$entry = [
				// {{actor}} created {{record_type}} `{{target}}`
				'variables' => [
					'record_type' => DevblocksPlatform::strLower($context_mft->name),
				],
				'urls' => [],
			];
			CerberusContexts::logActivity('record.created', $context_mft->id, $record_id, $entry);
		}
	}
	
	public static function logActivityRecordDelete($context, $record_ids, $record_labels=null) {
		// Polymorph
		if($context instanceof DevblocksExtensionManifest) {
			$context_mft = $context;
			
		} else if ($context instanceof Extension_DevblocksContext) {
			$context_mft = $context->manifest;
			
		} else if (is_string($context)) {
			if(!($context_mft = Extension_DevblocksContext::get($context, false)))
				return false; /** @var $context_mft DevblocksExtensionManifest */
			
		} else {
			return false;
		}
		
		// Ignore these record types
		if($context_mft->id == Context_Draft::ID)
			return true;
		
		if(is_numeric($record_ids) && !is_array($record_ids))
			$record_ids = [$record_ids];
		
		if(is_string($record_labels)) {
			$record_labels = [$record_labels];
		}
		
		// Lazy load the record labels, if needed
		if($record_ids && CerberusContexts::CONTEXT_COMMENT == $context_mft->id) {
			// Comment labels are their content, which shouldn't outlive the comment in the shared log (even if given)
			$models = DAO_Comment::getIds($record_ids);
			$record_labels = [];

			foreach($record_ids as $record_id) {
				$record_labels[] = ($model = $models[$record_id] ?? null)
					? sprintf('on %s #%d', DevblocksPlatform::strLower(Extension_DevblocksContext::get($model->context, false)->name ?? $model->context), $model->context_id)
					: ''
					;
			}

		} else if($record_ids && !$record_labels) {
			$models = CerberusContexts::getModels($context_mft->id, $record_ids);
			$dicts = DevblocksDictionaryDelegate::getDictionariesFromModels($models, $context_mft->id);
			$record_labels = array_column($dicts, '_label', 'id');
		}

		if(count($record_ids) === count($record_labels))
		foreach(array_combine($record_ids, $record_labels) as $record_id => $record_label) {
			$entry = [
				// {{actor}} deleted {{record_type}} `{{record_label}}` (#{{record_id}})
				'variables' => [
					'record_type' => DevblocksPlatform::strLower($context_mft->name),
					'record_context' => $context_mft->id,
					'record_id' => $record_id,
					'record_label' => $record_label,
				],
				'urls' => [],
			];
			CerberusContexts::logActivity('record.deleted', null, null, $entry);
		}
	}
	
	public static function getContextName(mixed $string, mixed $type) : string {
		if(!is_string($string))
			return '';
		
		if(!($ctx_manifest = Extension_DevblocksContext::getByAlias($string, false)))
			return '';
		
		if('id' == $type)
			return $ctx_manifest->id;
		
		if('uri' == $type)
			return $ctx_manifest->params['alias'];
		
		if(!($aliases = Extension_DevblocksContext::getAliasesForContext($ctx_manifest)))
			return '';
		
		if(isset($aliases[$type]))
			return $aliases[$type];
		
		return '';
	}
};

class DAO_Application extends Cerb_ORMHelper {
	private function __construct() {}

	static function getFields() {
		$validation = DevblocksPlatform::services()->validation();
		
		$validation
			->addField('_links')
			->string()
			->setMaxLength(65535)
			;
		
		return $validation->getFields();
	}

	static function getWhere($where=null, $sortBy='', $sortAsc=true, $limit=null) {
		return [
			0 => new Model_Application(),
		];
	}
}

class Model_Application extends DevblocksRecordModel {
	public $id = 0;
	public $name = 'Cerb';
}

class Context_Application extends Extension_DevblocksContext implements IDevblocksContextProfile {
	const ID = 'cerberusweb.contexts.app';
	const URI = 'app';
	
	static function isReadableByActor($models, $actor) {
		// Everyone can read
		return CerberusContexts::allowEverything($models);
	}

	static function isWriteableByActor($models, $actor) {
		return self::_isWriteableOnlyByAdmin($models, $actor);
	}
	
	static function isDeletableByActor($models, $actor) {
		return self::isWriteableByActor($models, $actor);
	}
	
	function profileGetUrl($context_id) {
		return null;
	}
	
	function profileGetFields($model=null) {
		$translate = DevblocksPlatform::getTranslationService();
		$properties = [];
		
		/* @var $model Model_Application */
		
		if(is_null($model))
			$model = new Model_Application();
		
		$properties['name'] = array(
			'label' => mb_ucfirst($translate->_('common.name')),
			'type' => Model_CustomField::TYPE_LINK,
			'value' => $model->id,
			'params' => [
				'context' => self::ID,
			],
		);
		
		$properties['id'] = array(
			'label' => DevblocksPlatform::translateCapitalized('common.id'),
			'type' => Model_CustomField::TYPE_NUMBER,
			'value' => $model->id,
		);
		
		return $properties;
	}
	
	function getRandom() {
		return 0;
	}

	function getMeta($context_id) {
		//$url_writer = DevblocksPlatform::services()->url();

		return array(
			'id' => 0,
			'name' => 'Cerb',
			'permalink' => null, //$url_writer->writeNoProxy('', true),
			'updated' => APP_BUILD,
		);
	}

	function getDefaultProperties() : array {
		return [
			'name',
		];
	}

	function getContext($object, &$token_labels, &$token_values, $prefix=null) {
		if(is_null($prefix))
			$prefix = 'Application:';

		$url_writer = DevblocksPlatform::services()->url();
		$fields = DAO_CustomField::getByContext(CerberusContexts::CONTEXT_APPLICATION);

		// Polymorph
		if(is_numeric($object)) {
			$object = new Model_Application();
			$object->name = 'Cerb';

		} elseif($object instanceof Model_Application) {
			// It's what we want already.
			DevblocksPlatform::noop();
		} elseif(is_array($object)) {
			$object = Cerb_ORMHelper::recastArrayToModel($object, 'Model_Application');

		} else {
			$object = null;
		}

		// Token labels
		$token_labels = array(
			'_label' => $prefix,
			'name' => $prefix . DevblocksPlatform::translate('common.name'),
		);

		// Token types
		$token_types = array(
			'_label' => 'context_url',
			'name' => Model_CustomField::TYPE_SINGLE_LINE,
		);

		// Custom field/fieldset token labels
		if(false !== ($custom_field_labels = $this->_getTokenLabelsFromCustomFields($fields, $prefix)) && is_array($custom_field_labels))
			$token_labels = array_merge($token_labels, $custom_field_labels);

		// Token values
		$token_values = [];

		$token_values['_context'] = Context_Application::ID;
		$token_values['_type'] = Context_Application::URI;
		$token_values['_types'] = $token_types;

		// Worker token values
		if(null != $object) {
			$token_values['_loaded'] = true;
			$token_values['_label'] = 'Cerb';
			$token_values['_image_url'] = $url_writer->writeNoProxy(sprintf('c=avatars&ctx=%s&id=%d', 'app', 0), true) . '?v=' . APP_BUILD;
			$token_values['name'] = 'Cerb';
		}

		return true;
	}

	function getKeyToDaoFieldMap() {
		return [
			'links' => '_links',
		];
	}
	
	function getKeyMeta($with_dao_fields=true) {
		return parent::getKeyMeta($with_dao_fields);
	}
	
	function getDaoFieldsFromKeyAndValue($key, $value, &$out_fields, $data, &$error) {
		switch(DevblocksPlatform::strLower($key)) {
		}
		
		return true;
	}

	function lazyLoadContextValues($token, $dictionary) {
		if(!isset($dictionary['id']))
			return;

		$context = CerberusContexts::CONTEXT_APPLICATION;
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
		return null;
	}

	function getView($context=null, $context_id=null, $options=[], $view_id=null) {
		return null;
	}
};

class CerberusLicense {
	private static ?CerberusLicense $instance = null;
	private $data = [];
	
	/**
	 * Commercial open source is the most constructive business model for our project.
	 * We trust you.
	 *
	 * We've spent decades working on this software. Please be honest!
	 * https://cerb.ai/pricing
	 */
	private function __construct() {
		try {
			$data = json_decode(DevblocksPlatform::getPluginSetting('cerberusweb.core', CerberusSettings::LICENSE, ''), true);
			$license = (null != $data) ? $data : [];
			
			$this->data = self::validate(
				base64_decode($license['data'] ?? ''),
				$license['company'] ?? null,
				$license['email'] ?? null
			) ?: [];
			
		} catch(Exception $e) {
			$this->data = [];
		}
	}
	
	public function __get($property) {
		switch($property) {
			default:
				return $this->data[$property] ?? null;
		}
	}

	// Without this, empty()/isset() on any license property answers from __isset() -- which doesn't
	// exist -- instead of __get(), and reads as unset no matter what the key holds.
	public function __isset($property) : bool {
		return isset($this->data[$property]);
	}

	public function isLicensed() : bool {
		if(CerberusApplication::isCerbCloud())
			return true;

		if(empty($this->key))
			return false;

		return is_null($this->upgrades) || $this->upgrades >= time();
	}

	/**
	 * @return CerberusLicense
	 */
	public static function getInstance() {
		if(is_null(self::$instance)) {
			self::$instance = new CerberusLicense();
		}
		return self::$instance;
	}

	/*
	 * Please purchase a legitimate license and help support the project.
	 * https://cerb.ai/pricing
	 */
	public static function validate($key, $company, $email) {
		try {
			$v = $m = [];
			
			foreach(['Key','Created','Updated','Upgrades','Seats'] as $f)
				$v[$f] = preg_match("/$f: (.*)/", $key, $m) ? trim($m[1]) : '';
			
			$w = intval($v['Seats']);
			// Upper-case first, or a key transcribed in lower case loses its A-F digits entirely
			$cd = preg_replace('/[^A-Z0-9]/', '', DevblocksPlatform::strUpper($v['Key']));
			
			$gm = function($d) {
				$p = explode('-', $d) + [0,0,0];
				return gmmktime(0, 0, 0, intval($p[1]), intval($p[2]), intval($p[0]));
			};
			
			$c = $gm($v['Created']);
			$u = $gm($v['Updated']);
			$e = $gm($v['Upgrades']);
			
			$h = sha1('cerb5')
				. sha1($company ?? '')
				. sha1($email ?? '')
				. sha1($w)
				. sha1(gmdate('Y-m-d', $c))
				. sha1(gmdate('Y-m-d', $e))
					|> sha1(...)
					|> DevblocksPlatform::strUpper(...)
					|> (fn($x) => str_split($x, 1));
			
			$bits = bindec(sprintf('%d%d%d%d',
				182 <= gmdate('z', $e),
				5 == gmdate('w', $e),
				'th' == gmdate('S', $e),
				1 == gmdate('w', $e)
			));
			
			$ok = 0 == strcasecmp(sprintf('%02X', strlen($company ?? '') + $w), substr($cd, 3, 2))
				&& hexdec(substr($cd, 5, 1)) == $bits
				&& 0 == strcasecmp($h[hexdec(substr($cd, 1, 2)) - hexdec(substr($cd, 0, 1))] ?? '', substr($cd, 0, 1))
				;
			
			return $ok ? [
				'key' => $v['Key'],
				'created' => $c,
				'updated' => $u,
				'upgrades' => $e,
				'company' => $company,
				'email' => $email,
				'seats' => $w,
				'data' => base64_encode($key),
			] : [];
			
		} catch(Throwable) { return []; }
	}

	public static function getReleases() {
		/*
		 * Major versions by release date (in GMT)
		 */
		return [
			'5.0.0' => gmmktime(0,0,0,4,22,2010),
			'5.1.0' => gmmktime(0,0,0,8,15,2010),
			'5.2.0' => gmmktime(0,0,0,11,1,2010),
			'5.3.0' => gmmktime(0,0,0,1,15,2011),
			'5.4.0' => gmmktime(0,0,0,4,27,2011),
			'5.5.0' => gmmktime(0,0,0,8,4,2011),
			'5.6.0' => gmmktime(0,0,0,10,4,2011),
			'5.7.0' => gmmktime(0,0,0,1,9,2012),
			'6.0.0' => gmmktime(0,0,0,5,28,2012),
			'6.1.0' => gmmktime(0,0,0,8,27,2012),
			'6.2.0' => gmmktime(0,0,0,11,26,2012),
			'6.3.0' => gmmktime(0,0,0,3,25,2013),
			'6.4.0' => gmmktime(0,0,0,6,3,2013),
			'6.5.0' => gmmktime(0,0,0,9,16,2013),
			'6.6.0' => gmmktime(0,0,0,1,31,2014),
			'6.7.0' => gmmktime(0,0,0,4,22,2014),
			'6.8.0' => gmmktime(0,0,0,9,15,2014),
			'6.9.0' => gmmktime(0,0,0,1,26,2015),
			'7.0.0' => gmmktime(0,0,0,5,26,2015),
			'7.1.0' => gmmktime(0,0,0,12,1,2015),
			'7.2.0' => gmmktime(0,0,0,5,1,2016),
			'7.3.0' => gmmktime(0,0,0,9,1,2016),
			'8.0.0' => gmmktime(0,0,0,5,26,2017),
			'8.1.0' => gmmktime(0,0,0,8,29,2017),
			'8.2.0' => gmmktime(0,0,0,10,30,2017),
			'8.3.0' => gmmktime(0,0,0,2,26,2018),
			'9.0.0' => gmmktime(0,0,0,8,6,2018),
			'9.1.0' => gmmktime(0,0,0,12,15,2018),
			'9.2.0' => gmmktime(0,0,0,2,28,2019),
			'9.3.0' => gmmktime(0,0,0,5,31,2019),
			'9.4.0' => gmmktime(0,0,0,9,30,2019),
			'9.5.0' => gmmktime(0,0,0,12,31,2019),
			'9.6.0' => gmmktime(0,0,0,5,31,2020),
			'10.0.0' => gmmktime(0,0,0,9,30,2020),
			'10.1.0' => gmmktime(0,0,0,12,31,2020),
			'10.2.0' => gmmktime(0,0,0,4,30,2021),
			'10.3.0' => gmmktime(0,0,0,12,31,2021),
			'10.4.0' => gmmktime(0,0,0,12,31,2022),
			'11.0.0' => gmmktime(0,0,0,9,30,2024),
			'11.1.0' => gmmktime(0,0,0,3,31,2025),
			'12.0.0' => gmmktime(0,0,0,6,30,2026),
		];
	}

	public static function getReleaseDate($version) {
		$latest_licensed = 0;
		$version_parts = explode("-",$version,2);
		$version = array_shift($version_parts);
		foreach(self::getReleases() as $release => $release_date) {
			if(version_compare($release, $version) <= 0)
				$latest_licensed = $release_date;
		}
		return $latest_licensed;
	}
};

class CerberusSettings {
	const HELPDESK_TITLE = 'helpdesk_title';
	const HELPDESK_FAVICON_URL = 'helpdesk_favicon_url';
	const UI_USER_LOGO_UPDATED_AT = 'ui_user_logo_updated_at';
	const UI_USER_STYLESHEET = 'ui_user_stylesheet';
	const UI_USER_STYLESHEET_UPDATED_AT = 'ui_user_stylesheet_updated_at';
	const ATTACHMENTS_ENABLED = 'attachments_enabled';
	const ATTACHMENTS_MAX_SIZE = 'attachments_max_size';
	const PARSER_AUTO_REQ = 'parser_autoreq';
	const PARSER_AUTO_REQ_EXCLUDE = 'parser_autoreq_exclude';
	const TICKET_MASK_FORMAT = 'ticket_mask_format';
	const AUTHORIZED_IPS = 'authorized_ips';
	const CONCURRENCY_LANES = 'concurrency_lanes';
	const CONCURRENCY_SLOTS = 'concurrency_slots';
	const LICENSE = 'license_json';
	const RELAY_DISABLE = 'relay_disable';
	const RELAY_DISABLE_AUTH = 'relay_disable_auth';
	const RELAY_SPOOF_FROM = 'relay_spoof_from';
	const SESSION_LIFESPAN = 'session_lifespan';
	const TIMEZONE = 'timezone';
	const TIME_FORMAT = 'time_format';
	const HTML_NO_STRIP_MICROSOFT = 'html_no_strip_microsoft';
	const MAIL_DEFAULT_FROM_ID = 'mail_default_from_id';
	const MAIL_AUTOMATED_TEMPLATES = 'mail_automated_templates';
	const AUTH_MFA_ALLOW_REMEMBER = 'auth_mfa_allow_remember';
	const AUTH_MFA_REMEMBER_DAYS = 'auth_mfa_remember_days';
	const AUTH_SSO_SERVICE_IDS = 'auth_sso_service_ids';
	const AUTH_DEFAULT_WORKER_DISABLE_PASSWORD = 'auth_new_worker_disable_password';
	const AUTH_DEFAULT_WORKER_REQUIRE_MFA = 'auth_new_worker_require_mfa';
	const MAIL_HTML_IMAGE_PROXY_TIMEOUT_MS = 'mail_html_image_proxy_timeout_ms';
	const MAIL_HTML_IMAGE_PROXY_REDIRECTS_DISABLED = 'mail_html_image_proxy_redirects_disabled';
	const MAIL_HTML_IMAGE_PROXY_ALLOWLIST = 'mail_html_image_allowlist';
	const MAIL_HTML_IMAGE_PROXY_BLOCKLIST = 'mail_html_image_blocklist';
	const MAIL_HTML_IMAGE_SECRET = 'mail_html_image_secret';
	const MAIL_HTML_LINKS_WHITELIST = 'mail_html_links_whitelist';
};

class CerberusSettingsDefaults {
	const HELPDESK_TITLE = 'Cerb';
	const UI_USER_LOGO_UPDATED_AT = 0;
	const UI_USER_STYLESHEET = '';
	const UI_USER_STYLESHEET_UPDATED_AT = 0;
	const ATTACHMENTS_ENABLED = 1;
	const ATTACHMENTS_MAX_SIZE = 10;
	const PARSER_AUTO_REQ = 0;
	const PARSER_AUTO_REQ_EXCLUDE = '';
	const TICKET_MASK_FORMAT = 'LLL-NNNNN-NNN';
	const AUTHORIZED_IPS = "127.0.0.1\n::1\n";
	const RELAY_DISABLE = 0;
	const RELAY_DISABLE_AUTH = 0;
	const RELAY_SPOOF_FROM = 0;
	const SESSION_LIFESPAN = 0;
	const TIME_FORMAT = 'D, d M Y h:i a';
	const TIMEZONE = '';
	const HTML_NO_STRIP_MICROSOFT = 0;
	const MAIL_DEFAULT_FROM_ID = 0;
	const MAIL_AUTOMATED_TEMPLATES = "{\"worker_invite\":{\"send_from_id\":\"0\",\"send_as\":\"Cerb\",\"subject\":\"Welcome to Cerb!\",\"body\":\"Welcome, {{worker_first_name}}!\\r\\n\\r\\nYour team has invited you to create a Cerb login at:\\r\\n{{url}}\\r\\n\"},\"worker_recover\":{\"send_from_id\":\"0\",\"send_as\":\"Cerb\",\"subject\":\"Your account recovery confirmation code\",\"body\":\"Hi, {{worker_first_name}}.\\r\\n\\r\\nWe recently received a request to reset your account's login information.\\r\\n\\r\\nHere's your account reset confirmation code: {{code}}\\r\\n\\r\\nIP: {{ip}}\\r\\n\\r\\nIf you didn't initiate this request, please forward this message to a system administrator.\"}}";
	const AUTH_DEFAULT_WORKER_DISABLE_PASSWORD = 0;
	const AUTH_DEFAULT_WORKER_REQUIRE_MFA = 0;
	const AUTH_MFA_ALLOW_REMEMBER = 0;
	const AUTH_MFA_REMEMBER_DAYS = 0;
	const AUTH_SSO_SERVICE_IDS = "";
};

class Cerb_DevblocksSessionHandler implements IDevblocksHandler_Session, SessionUpdateTimestampHandlerInterface {
	private string $_data = '';
	private ?string $_read_token = null;

	static function getStatelessUris() : array {
		// No cookie for resources or icons
		return [
			'apple-touch-icon.png',
			'apple-touch-icon-precomposed.png',
			'favicon.ico',
			'cron',
			'debug',
			'portal',
			'resource',
			'update',
			'webhooks',
		];
	}
	
	static function isReady() : bool {
		$tables = DevblocksPlatform::getDatabaseTables();
		
		if(!array_key_exists('devblocks_session', $tables))
			return false;
		
		return true;
	}
	
	function open($path, $name): bool {
		return true;
	}

	function close() : bool {
		return true;
	}

	function read($id): false|string {
		$db = DevblocksPlatform::services()->database();
		
		if(!self::isReady())
			return '';
		
		if(null != (@$session = $db->GetRowReader(sprintf("SELECT session_id, session_data, updated FROM devblocks_session WHERE session_token = %s", $db->qstr($id))))) {
			// Record activity on the session with a cool-down of 120 seconds
			if(
				array_key_exists('updated', $session)
				&& (time() - $session['updated'] >= 120)
			) {
				$db->ExecuteMaster(sprintf("UPDATE devblocks_session SET updated=%d WHERE session_token = %s",
					time(),
					$db->qstr($id)
				), _DevblocksDatabaseManager::OPT_NO_READ_AFTER_WRITE);
			}

			$this->_data = $session['session_data'];
			$this->_read_token = $id;
			return $this->_data;
		}

		return '';
	}

	function write(string $id, string $data): bool {
		// Nothing changed!
		if($this->_data==$data) {
			return true;
		}

		$active_worker = CerberusApplication::getActiveWorker();
		$user_id = !is_null($active_worker) ? $active_worker->id : 0;
		
		// (ACL) An impersonating session belongs to the admin, so ending the admin's sessions ends it too
		if(($visit = CerberusApplication::getVisit()) && $visit->isImposter() && ($imposter = $visit->getImposter()))
			$user_id = $imposter->id;
		
		$user_ip = DevblocksPlatform::getClientIp();
		$user_agent = (isset($_SERVER['HTTP_USER_AGENT'])) ? $_SERVER['HTTP_USER_AGENT'] : '';

		$db = DevblocksPlatform::services()->database();
		
		if(!self::isReady())
			return true;

		// Update
		$sql = sprintf("UPDATE devblocks_session SET updated=%d, session_data=%s, user_id=%d, user_ip=%s, user_agent=%s WHERE session_token=%s",
			time(),
			$db->qstr($data),
			$user_id,
			$db->qstr($user_ip),
			$db->qstr($user_agent),
			$db->qstr($id)
		);
		$db->ExecuteMaster($sql, _DevblocksDatabaseManager::OPT_NO_READ_AFTER_WRITE);

		if(0==$db->Affected_Rows()) {
			// (Security) A session that existed when this request read it was deleted since (e.g. signed
			// out, ended by an admin or a password reset), so don't create it again
			if($this->_read_token === $id)
				return true;
			
			// Insert
			$sql = sprintf("INSERT IGNORE INTO devblocks_session (session_id, session_token, created, updated, user_id, user_ip, user_agent, session_data) ".
				"VALUES (%s, %s, %d, %d, %d, %s, %s, %s)",
				$db->qstr(sha1(random_bytes(255))),
				$db->qstr($id),
				time(),
				time(),
				$user_id,
				$db->qstr($user_ip),
				$db->qstr($user_agent),
				$db->qstr($data)
			);
			$db->ExecuteMaster($sql, _DevblocksDatabaseManager::OPT_NO_READ_AFTER_WRITE);
		}

		$this->_data = $data;
		return true;
	}

	function destroy($id): bool {
		$db = DevblocksPlatform::services()->database();

		if(!self::isReady())
			return false;
		
		// (Security) Always by the cookie value, so rotating a session at login removes the old one
		$db->ExecuteMaster(sprintf("DELETE FROM devblocks_session WHERE session_token = %s", $db->qstr($id)));
		return true;
	}
	
	/**
	 * Strict session mode: only use a session ID that we issued and still have.
	 */
	function validateId(string $id): bool {
		$db = DevblocksPlatform::services()->database();
		
		if(!self::isReady())
			return false;
		
		return (bool) $db->GetOneMaster(sprintf("SELECT 1 FROM devblocks_session WHERE session_token = %s", $db->qstr($id)));
	}
	
	function updateTimestamp(string $id, string $data): bool {
		// read() already records activity on the session
		return true;
	}
	
	/**
	 * Delete sessions by their row ID (e.g. from Setup > Sessions), never the cookie value.
	 */
	static function destroyByIds(array $ids) : bool {
		$db = DevblocksPlatform::services()->database();
		
		if(!self::isReady())
			return false;
		
		$ids = array_filter($ids, fn($id) => is_string($id) && 40 == strlen($id) && ctype_xdigit($id));
		
		if(!$ids)
			return true;
		
		$db->ExecuteMaster(sprintf("DELETE FROM devblocks_session WHERE session_id IN (%s)",
			implode(',', array_map(fn($id) => $db->qstr($id), $ids))
		));
		
		return true;
	}

	public static function maint() : bool {
		$db = DevblocksPlatform::services()->database();
		
		if(!self::isReady())
			return false;
		
		// Clear abandoned unauthenticated sessions after 15 mins
		$db->ExecuteMaster(sprintf("DELETE FROM devblocks_session WHERE user_id = 0 AND updated < %d", time()-900));
		
		// We ignore caller's $maxlifetime (session.gc_maxlifetime) on purpose.
		// Look up Cerb's session max lifetime
		$max_lifetime = DevblocksPlatform::getPluginSetting('cerberusweb.core', CerberusSettings::SESSION_LIFESPAN, CerberusSettingsDefaults::SESSION_LIFESPAN);
		
		if(!$max_lifetime)
			$max_lifetime = 86400;
		
		// Clear any remaining (authenticated) sessions older than the max idle lifetime
		$db->ExecuteMaster(sprintf("DELETE FROM devblocks_session WHERE updated < %d",time()-$max_lifetime));
		return true;
	}
	
	function gc($max_lifetime): false|int {
		return self::maint();
	}

	static function getAll() {
		$db = DevblocksPlatform::services()->database();

		if(!self::isReady())
			return false;

		return $db->GetArrayMaster("SELECT session_id, created, updated, user_id, user_ip, user_agent, session_data FROM devblocks_session");
	}
	
	static function getLoggedInSeats($idle_secs=900) {
		$db = DevblocksPlatform::services()->database();

		if(!self::isReady())
			return false;
		
		return $db->GetArrayMaster(sprintf(
			"SELECT DISTINCT user_id FROM devblocks_session WHERE user_id > 0 AND updated >= %d",
			time()-$idle_secs
		));
	}

	static function destroyAll() {
		$db = DevblocksPlatform::services()->database();

		if(!self::isReady())
			return false;

		$db->ExecuteMaster("DELETE FROM devblocks_session");
		
		return true;
	}

	static function destroyByWorkerIds($ids) {
		if(!self::isReady())
			return false;

		if(!is_array($ids))
			$ids = [$ids];
		
		$ids = DevblocksPlatform::sanitizeArray($ids, 'int');

		$ids_list = implode(',', $ids);

		if(empty($ids_list))
			return;

		$db = DevblocksPlatform::services()->database();
		$db->ExecuteMaster(sprintf("DELETE FROM devblocks_session WHERE user_id IN (%s)", $ids_list));
		
		return true;
	}
};

class CerberusVisit extends DevblocksVisit {
	private $worker_id;
	private $imposter_id;

	const KEY_VIEW_LAST_ACTION = 'view_last_action';
	const KEY_MY_WORKSPACE = 'view_my_workspace';
	const KEY_WORKFLOW_FILTER = 'workflow_filter';

	public function __construct() {
		$this->worker_id = null;
		$this->imposter_id = null;
	}

	/**
	 * @return Model_Worker
	 */
	public function getWorker() {
		if(empty($this->worker_id))
			return null;

		return DAO_Worker::get($this->worker_id);
	}

	public function setWorker(?Model_Worker $worker=null) : void {
		if(is_null($worker)) {
			$this->worker_id = null;

		} else {
			$this->worker_id = $worker->id;

			// Language
			if($worker->language) {
				$_SESSION['locale'] = $worker->language;
				DevblocksPlatform::setLocale($worker->language);
			}

			// Timezone
			if($worker->timezone) {
				$_SESSION['timezone'] = $worker->timezone;
				DevblocksPlatform::setTimezone($worker->timezone);
			}

			// Time format
			if($worker->time_format) {
				$_SESSION['time_format'] = $worker->time_format;
				DevblocksPlatform::setDateTimeFormat($worker->time_format);
			}
		}
	}

	public function isImposter() {
		return !empty($this->imposter_id);
	}

	/**
	 * @return Model_Worker
	 */
	public function getImposter() {
		if(empty($this->imposter_id))
			return null;

		return DAO_Worker::get($this->imposter_id);
	}

	public function setImposter(?Model_Worker $worker=null) : void {
		if(is_null($worker)) {
			$this->imposter_id = null;
		} else {
			$this->imposter_id = $worker->id;
		}
	}
};

class CerbLoginWorkerAuthState {
	private static $_instance = null;
	
	private $consent_granted_for = [];
	private $email = null;
	private $is_automations_triggered = false;
	private $is_consent_given = false;
	private $is_consent_required = false;
	private $is_mfa_authenticated = false;
	private $is_mfa_required = false;
	private $is_motd_confirmed = false;
	private $is_password_authenticated = false;
	private $is_sso_authenticated = false;
	private $motd = [];
	private $params = [];
	private $redirect_uris = [];
	private $time_created_at = 0;
	private $time_consented_at = 0;
	private $time_mfa_challenged_at = 0;
	private $was_consent_asked = false;
	private $worker_id = 0;
	
	private $worker = null;
	
	static function getInstance() {
		if(!is_null(self::$_instance))
			return self::$_instance;
		
		@$session_state =& $_SESSION['login.state'];
		
		if(
			!$session_state 
			|| $session_state instanceof __PHP_Incomplete_Class
			|| $session_state->time_created_at + 1200 < time() // expire after 20 minutes
		) {
			$session_state = new CerbLoginWorkerAuthState();
		}
		
		self::$_instance = $session_state;
		return self::$_instance;
	}
	
	private function __construct() {
		$this->time_created_at = time();
		
		// If we know the email from a cookie, use it
		if(array_key_exists('cerb_login_email', $_COOKIE))
			$this->email = $_COOKIE['cerb_login_email'];
	}
	
	function __serialize() {
		return [
			'consent_granted_for' => $this->consent_granted_for,
			'email' => $this->email,
			'is_automations_triggered' => $this->is_automations_triggered,
			'is_consent_given' => $this->is_consent_given,
			'is_consent_required' => $this->is_consent_required,
			'is_mfa_authenticated' => $this->is_mfa_authenticated,
			'is_mfa_required' => $this->is_mfa_required,
			'is_motd_confirmed' => $this->is_motd_confirmed,
			'is_password_authenticated' => $this->is_password_authenticated,
			'is_sso_authenticated' => $this->is_sso_authenticated,
			'motd' => $this->motd,
			'params' => $this->params,
			'redirect_uris' => $this->redirect_uris,
			'time_created_at' => $this->time_created_at,
			'time_consented_at' => $this->time_consented_at,
			'time_mfa_challenged_at' => $this->time_mfa_challenged_at,
			'was_consent_asked' => $this->was_consent_asked,
			'worker_id' => $this->worker_id,
		];
	}
	
	function __unserialize(array $data) {
		$this->consent_granted_for = $data['consent_granted_for'];
		$this->email = $data['email'];
		$this->is_automations_triggered = $data['is_automations_triggered'];
		$this->is_consent_given = $data['is_consent_given'];
		$this->is_consent_required = $data['is_consent_required'];
		$this->is_mfa_authenticated = $data['is_mfa_authenticated'];
		$this->is_mfa_required = $data['is_mfa_required'];
		$this->is_motd_confirmed = $data['is_motd_confirmed'];
		$this->is_password_authenticated = $data['is_password_authenticated'];
		$this->is_sso_authenticated = $data['is_sso_authenticated'];
		$this->motd = $data['motd'];
		$this->params = $data['params'];
		$this->redirect_uris = $data['redirect_uris'];
		$this->time_created_at = $data['time_created_at'];
		$this->time_consented_at = $data['time_consented_at'];
		$this->time_mfa_challenged_at = $data['time_mfa_challenged_at'];
		$this->was_consent_asked = $data['was_consent_asked'];
		$this->worker_id = $data['worker_id'];
		
		if($this->worker_id)
			$this->setWorker(DAO_Worker::get($this->worker_id));
	}
	
	function destroy() {
		self::$_instance = null;
		unset($_SESSION['login.state']);
	}
	
	function clearAuthState() {
		$this->motd = [];
		// Every login runs the login automations (and any MOTD) for the worker signing in
		$this->is_automations_triggered = false;
		$this->is_motd_confirmed = false;

		return $this
			->setWorker(null)
			->setParams([])
			->setConsentGrantedFor([])
			->setIsConsentGiven(false)
			->setIsMfaAuthenticated(false)
			->setIsMfaRequired(false)
			->setIsPasswordAuthenticated(false)
			->setIsSSOAuthenticated(false)
			->setTimeConsentedAt(0)
			->setTimeMfaChallengedAt(0)
			->setWasConsentAsked(false)
			;
	}

	function clearRedirectUris() {
		$this->redirect_uris = [];
		return $this;
	}
	
	function getEmail() {
		return $this->email;
	}
	
	/**
	 * 
	 * @return boolean
	 */
	function isAuthenticated(array $options=[]) {
		if(!$this->getWorker())
			return false;
		
		if(!(array_key_exists('ignore_mfa', $options) && $options['ignore_mfa']))
		if($this->isMfaRequired() && !$this->isMfaAuthenticated())
			return false;
		
		if($this->isSSOAuthenticated())
			return true;
		
		if(!$this->isPasswordAuthenticated())
			return false;
		
		return true;
	}
	
	function isAutomationsTriggered() {
		return $this->is_automations_triggered;
	}
	
	function isConsentGiven() {
		return $this->is_consent_given;
	}
	
	function isConsentRequired() {
		return $this->is_consent_required;
	}
	
	function isMfaAuthenticated() {
		return $this->is_mfa_authenticated;
	}
	
	function isMfaRequired() {
		return $this->is_mfa_required;
	}
	
	function isMotdConfirmed() : bool {
		return $this->is_motd_confirmed;
	}
	
	function isPasswordAuthenticated() {
		return $this->worker_id && $this->is_password_authenticated;
	}
	
	function isSSOAuthenticated() {
		return $this->is_sso_authenticated;
	}
	
	function getParam($key, $default=null) {
		if(array_key_exists($key, $this->params))
			return $this->params[$key];
		
		return $default;
	}
	
	function popRedirectUri() {
		return array_pop($this->redirect_uris);
	}

	function pushRedirectUri($uri, $replace=false) {
		if($replace)
			$this->redirect_uris = [];

		$this->redirect_uris[] = $uri;
		return $this;
	}

	/**
	 * Validates that a candidate post-login redirect URI is either a relative
	 * path or an absolute URL whose origin matches our own base URL. Used to
	 * gate values that arrive from outside our trust boundary (e.g. SAML
	 * RelayState echoed from the IdP) before they reach `redirectURL()`.
	 */
	public static function isSafeRedirectUri(?string $uri): bool {
		if(!$uri)
			return false;
		
		// Browsers treat backslashes as slashes, and ignore leading whitespace and control characters
		if(preg_match('#^\s|[\\\\\x00-\x1f\x7f]#', $uri))
			return false;

		if(!is_array($url_parts = parse_url($uri)))
			return false;

		// Form 1: relative path only (no scheme, host, port, user, etc.)
		if(
			array_key_exists('path', $url_parts)
			&& !array_diff(array_keys($url_parts), ['path','query'])
		) {
			// Not protocol-relative
			return !DevblocksPlatform::strStartsWith($uri, '//');
		}
		
		// No credentials in the authority
		if(array_key_exists('user', $url_parts) || array_key_exists('pass', $url_parts))
			return false;

		// Form 2: absolute URL whose origin matches our own base URL
		if(!is_array($base_parts = parse_url(DevblocksPlatform::services()->url()->write('', true))))
			return false;

		return (
			($url_parts['scheme'] ?? '') === ($base_parts['scheme'] ?? '')
			&& ($url_parts['host'] ?? '') === ($base_parts['host'] ?? '')
			&& ($url_parts['port'] ?? null) === ($base_parts['port'] ?? null)
		);
	}
	
	function getMotd() : array {
		return $this->motd;
	}
	
	function getWorker() {
		return $this->worker;
	}
	
	function getWorkerId() : int {
		return $this->worker_id;
	}
	
	function setEmail($email) {
		$url_writer = DevblocksPlatform::services()->url();
		
		$this->email = DevblocksPlatform::strLower($email);
		
		// Set a cookie
		setcookie(
			'cerb_login_email',
			$email,
			[
				'expires' => time()+30*86400,
				'path' => $url_writer->write('c=login',false,false), 
				'domain' => '',
				'secure' => $url_writer->isSSL(),
				'httponly' => true,
				'samesite' => 'Lax',
			]
		);
		
		return $this;
	}
	
	function setIsAutomationsTriggered($bool) {
		$this->is_automations_triggered = boolval($bool);
		return $this;
	}
	
	function setIsConsentGiven($bool) {
		$this->is_consent_given = boolval($bool);
		return $this;
	}
	
	function setIsConsentRequired(array $params) {
		$this->is_consent_required = $params ?: false;
		return $this;
	}
	
	function setConsentGrantedFor(array $params) {
		$scope_ids = array_values(array_unique($params['scopes'] ?? []));
		sort($scope_ids);
		
		$this->consent_granted_for = [
			'client_id' => strval($params['client_id'] ?? ''),
			'scopes' => $scope_ids,
		];
		
		return $this;
	}
	
	/**
	 * (Security) Give the browser a new session ID whenever a sign-in step succeeds, so a session ID
	 * that someone else knew (or planted) before that step can't share the result.
	 */
	private function _rotateSessionId() : void {
		static $is_rotated = false;
		
		if($is_rotated || PHP_SESSION_ACTIVE != session_status() || headers_sent())
			return;
		
		if(session_regenerate_id(true))
			$is_rotated = true;
	}
	
	function setIsPasswordAuthenticated($bool) {
		$this->is_password_authenticated = boolval($bool);
		
		if($this->is_password_authenticated)
			$this->_rotateSessionId();

		// Require MFA as soon as a password is accepted, rather than relying on a later step in the login flow
		if(
			$this->is_password_authenticated
			&& ($worker = $this->getWorker())
			&& (
				$worker->is_mfa_required
				|| null !== DAO_WorkerPref::get($worker->id, 'mfa.totp.seed', null)
			)
		) {
			$this->setIsMfaRequired(true);
		}

		return $this;
	}
	
	function setIsMfaAuthenticated($bool) {
		$this->is_mfa_authenticated = boolval($bool);
		
		if($this->is_mfa_authenticated)
			$this->_rotateSessionId();
		
		return $this;
	}
	
	function setIsMfaRequired($bool) {
		$this->is_mfa_required = boolval($bool);
		return $this;
	}
	
	function setMotd(array $motd) {
		$this->motd = $motd;
		return $this;
	}
	
	function setIsMotdConfirmed($bool) {
		$this->is_motd_confirmed = boolval($bool);
		return $this;
	}
	
	function setIsSSOAuthenticated($bool) {
		$this->is_sso_authenticated = boolval($bool);
		
		if($this->is_sso_authenticated)
			$this->_rotateSessionId();
		
		return $this;
	}
	
	function setParams(array $params) {
		$this->params = $params;
		return $this;
	}
	
	function setParam($key, $value) {
		$this->params[$key] = $value;
		
		// Account recovery steps
		if(in_array($key, ['recover.code.given', 'recover.verified']) && $value)
			$this->_rotateSessionId();
		
		return $this;
	}
	
	function setParamIncr($key, $n, $min=PHP_INT_MIN, $max=PHP_INT_MAX) {
		$value = intval($this->params[$key] ?? 0);
		$this->params[$key] = DevblocksPlatform::intClamp($value + intval($n), $min, $max);
		return $this;
	}
	
	function setParamDecr($key, $n, $min=PHP_INT_MIN, $max=PHP_INT_MAX) {
		$value = intval($this->params[$key] ?? 0);
		$this->params[$key] = DevblocksPlatform::intClamp($value - intval($n), $min, $max);
		return $this;
	}
	
	function setTimeConsentedAt($time) {
		$this->time_consented_at = intval($time);
		return $this;
	}
	
	function setTimeMfaChallengedAt($time) {
		$this->time_mfa_challenged_at = intval($time);
		return $this;
	}
	
	function setWasConsentAsked($bool) {
		$this->was_consent_asked = boolval($bool);
		return $this;
	}
	
	function setWorker($worker) {
		if(!($worker instanceof Model_Worker)) {
			$this->worker_id = 0;
			$this->worker = null;
			
		} else {
			$this->worker_id = $worker->id;
			$this->worker = $worker;
		}
		
		return $this;
	}
	
	function unsetParam($key) {
		unset($this->params[$key]);
		return $this;
	}
	
	// Without matching the grant, a consent left behind by an abandoned flow auto-approves the next app to ask
	function wasConsentAskedFor(string $client_id, array $scope_ids) : bool {
		if(!$client_id || !$this->was_consent_asked)
			return false;
		
		if(($this->consent_granted_for['client_id'] ?? '') !== $client_id)
			return false;
		
		$scope_ids = array_values(array_unique($scope_ids));
		sort($scope_ids);
		
		return ($this->consent_granted_for['scopes'] ?? []) === $scope_ids;
	}
	
	function wasConsentAsked() {
		return $this->was_consent_asked;
	}
};

class Cerb_ORMHelper extends DevblocksORMHelper {
	/**
	 * @override
	 * @return array
	 */
	protected static function getFields() {
		return [];
	}

	public static function escape($str) {
		$db = DevblocksPlatform::services()->database();
		return $db->escape($str);
	}

	public static function qstr($str) {
		$db = DevblocksPlatform::services()->database();
		return $db->qstr($str);
	}
	
	public static function qstrArray(array $arr) {
		$db = DevblocksPlatform::services()->database();
		return $db->qstrArray($arr);
	}

	static function recastArrayToModel($array, $model_class) {
		if(false == ($model = new $model_class))
			return false;

		if(is_array($array))
		foreach($array as $k => $v) {
			$model->$k = $v;
		}

		return $model;
	}
	
	/**
	 * @param array $fields
	 * @param mixed $model
	 * @return array
	 */
	static function uniqueFields(array $fields, $model) : array {
		if(is_object($model))
			$model = (array) $model;

		if(!is_array($model))
			return [];

		foreach($fields as $k => $v) {
			if(isset($model[$k]) && $model[$k] == $v)
				unset($fields[$k]);
		}

		return $fields;
	}

	/**
	 *
	 * @param array $ids
	 * @return DevblocksRecordModel[]
	 */
	static function getIds(array $ids) : array {
		if(empty($ids))
			return [];
		
		if(method_exists(get_called_class(), 'getAll')) {
			if(!($results = static::getAll()) || !is_array($results))
				$results = [];
			
			$results = array_intersect_key($results, array_fill_keys($ids, true));
			
		} else {
			if(!method_exists(get_called_class(), 'getWhere'))
				return [];
			
			$ids = DevblocksPlatform::sanitizeArray($ids, 'int');
			
			$results = static::getWhere(sprintf("id IN (%s)",
				implode(',', $ids)
			));
		}
		
		if(!is_array($results))
			return [];
		
		$models = [];
		
		// Sort $models in the same order as $ids
		foreach($ids as $id) {
			if(array_key_exists($id, $results))
				$models[$id] = $results[$id];
		}
		
		return $models;
	}

	static protected function paramExistsInSet($key, $params) {
		$exists = false;

		if(is_array($params))
		array_walk_recursive($params, function($param) use ($key, &$exists) {
			if($param instanceof DevblocksSearchCriteria
				&& 0 == strcasecmp($param->field, $key))
					$exists = true;
		});

		return $exists;
	}

	static protected function _getRandom($table, $pkey='id') {
		$db = DevblocksPlatform::services()->database();
		$offset = intval($db->GetOneReader(sprintf("SELECT ROUND(RAND()*(SELECT COUNT(*)-1 FROM %s))", $db->escape($table))));

		// An EMPTY table gives `COUNT(*)-1` = -1, and `LIMIT -1,1` is a SQL SYNTAX ERROR rather than an empty
		// result -- so a record type with no rows yet took down whatever asked it for a random one (the
		// simulator prefills a record-typed input this way).
		if($offset < 0)
			return null;

		return $db->GetOneReader(sprintf("SELECT %s FROM %s LIMIT %d,1",$db->escape($pkey), $db->escape($table), $offset));
	}

	static function _searchComponentsVirtualOwner(&$param, &$join_sql, &$where_sql) {
		$worker_ids = DevblocksPlatform::sanitizeArray($param->value, 'integer', array('nonzero','unique'));

		// Join and return anything
		if(DevblocksSearchCriteria::OPER_TRUE == $param->operator) {
			$param->operator = DevblocksSearchCriteria::OPER_IS_NOT_NULL;

		} else {
			if(empty($param->value)) {
				switch($param->operator) {
					case DevblocksSearchCriteria::OPER_IN:
						$param->operator = DevblocksSearchCriteria::OPER_IS_NULL;
						break;
					case DevblocksSearchCriteria::OPER_NIN:
						$param->operator = DevblocksSearchCriteria::OPER_IS_NOT_NULL;
						break;
				}
			}

			switch($param->operator) {
				case DevblocksSearchCriteria::OPER_IN:
					$where_sql .= sprintf("AND owner_context = %s AND owner_context_id IN (%s) ",
						self::qstr(CerberusContexts::CONTEXT_WORKER),
						implode(',', $worker_ids)
					);
					break;
				case DevblocksSearchCriteria::OPER_IN_OR_NULL:
				case DevblocksSearchCriteria::OPER_IS_NULL:
					$worker_ids[] = 0;
					$where_sql .= sprintf("AND owner_context = %s AND owner_context_id IN (%s) ",
						self::qstr(CerberusContexts::CONTEXT_WORKER),
						implode(',', $worker_ids)
					);
					break;
				case DevblocksSearchCriteria::OPER_NIN:
					$where_sql .= sprintf("AND owner_context = %s AND owner_context_id NOT IN (%s) ",
						self::qstr(CerberusContexts::CONTEXT_WORKER),
						implode(',', $worker_ids)
					);
					break;
				case DevblocksSearchCriteria::OPER_IS_NOT_NULL:
					$where_sql .= sprintf("AND owner_context = %s AND owner_context_id NOT = 0 ",
						self::qstr(CerberusContexts::CONTEXT_WORKER)
					);
					break;
				case DevblocksSearchCriteria::OPER_NIN_OR_NULL:
					$worker_ids[] = 0;
					$where_sql .= sprintf("AND owner_context = %s AND owner_context_id NOT IN (%s) ",
						self::qstr(CerberusContexts::CONTEXT_WORKER),
						implode(',', $worker_ids)
					);
					break;
			}
		}
	}
	
	public static function generateRecordExploreSet(string $view_id, int $explore_from=0) : DevblocksHttpResponse {
		$active_worker = CerberusApplication::getActiveWorker();
		$url_writer = DevblocksPlatform::services()->url();
		
		if(!($view = C4_AbstractViewLoader::getView($view_id)))
			CerberusApplication::respondWithErrorReason(CerbErrorReason::NotFound);
		
		$view->setAutoPersist(false);
		
		if(!($view_context = $view->getContext()))
			CerberusApplication::respondWithErrorReason(CerbErrorReason::NotFound);
		
		if(!($record_type_mft = Extension_DevblocksContext::getByAlias($view_context)))
			DevblocksPlatform::dieWithHttpError(null, 404);
		
		if('POST' != DevblocksPlatform::getHttpMethod())
			DevblocksPlatform::dieWithHttpError(null, 405);
		
		// Generate hash
		$hash = md5($view_id.$active_worker->id.microtime(true).mt_rand(0,PHP_INT_MAX));
		
		// Page start
		if(empty($explore_from)) {
			$orig_pos = 1+($view->renderPage * $view->renderLimit);
		} else {
			$orig_pos = 1;
		}
		
		$view->renderPage = 0;
		$view->renderLimit = 250;
		$pos = 0;
		$max_pages = 4;
		
		// Smaller page limit for tickets and messages
		if(in_array($record_type_mft->id, [CerberusContexts::CONTEXT_TICKET, CerberusContexts::CONTEXT_MESSAGE])) {
			$max_pages = defined('APP_OPT_EXPLORE_MAX_PAGES') ? APP_OPT_EXPLORE_MAX_PAGES : 4;
		}
		
		do {
			$items = [];
			$total = 0;
			
			$dicts = DevblocksDictionaryDelegate::getDictionariesFromModels(
				$view->getDataAsObjects(null, $total),
				$record_type_mft->id,
				[]
			);
			
			if(!is_array($dicts))
				$dicts = [];
			
			// Summary row
			if(0 == $view->renderPage) {
				$item = new Model_ExplorerSet();
				$item->hash = $hash;
				$item->pos = $pos++;
				$item->params = [
					'title' => $view->name,
					'created' => time(),
					'worker_id' => $active_worker->id,
					'total' => min($total, $max_pages * $view->renderLimit),
					'return_url' => $_SERVER['HTTP_REFERER'] ?? $url_writer->writeNoProxy('c=search&type=' . $record_type_mft->params['uri'], true),
				];
				$items[] = $item;
				
				$view->renderTotal = false; // speed up subsequent pages
			}
			
			$record_url_key = 'record_url';
			
			foreach($dicts as $index => $dict) {
				if($index == $explore_from)
					$orig_pos = $pos;
			
				$item = new Model_ExplorerSet();
				$item->hash = $hash;
				$item->pos = $pos++;
				$item->params = [
					'id' => $dict->get('id'),
					'url' => $dict->get($record_url_key),
				];
				$items[] = $item;
			}
			
			DAO_ExplorerSet::createFromModels($items);
			
			$view->renderPage++;
			
		} while(!empty($dicts) && $view->renderPage < $max_pages);
		
		return new DevblocksHttpResponse(array('explore', $hash, $orig_pos));
	}
};

class _CerbApplication_KataAutocompletions {
	function fromSchema(array $schema) {
		$autocompletions = [];
		
		// Crawl schema to create automation suggestions
		
		$recurse = function($object, $stack=[]) use (&$recurse, &$autocompletions) {
			$parent_key = $stack ? (implode(':', $stack) . ':') : '';
			
			foreach($object['attributes'] ?? [] as $attribute_key => $attribute) {
				$stack[] = $attribute_key;
				$attribute_types = $attribute['types'] ?? []; 
				
				if(array_key_exists('object', $attribute_types)) {
					$autocompletions[$parent_key][] = $attribute_key . ':';
					$recurse($attribute['types']['object'], $stack);
					
				} else if(array_key_exists('bool', $attribute_types)) {
					$autocompletions[$parent_key][] = $attribute_key . '@bool:';
					
				} else {
					$autocompletions[$parent_key][] = $attribute_key . ':';
				}
				
				array_pop($stack);
			}
		};
		
		$recurse($schema['schema']);
		
		return $autocompletions;
	}
	
	function automationEvent() {
		return [
			'' => [
				[
					'caption' => 'automation:',
					'snippet' => 'automation/${1:name}:'
				]
			],
			'automation:' => [
				[
					'caption' => 'uri:',
					'snippet' => 'uri: cerb:automation:${1:name}'
				],
				[
					'caption' => 'disabled:',
					'snippet' => 'disabled@bool: ${1:yes}'
				],
				'inputs:'
			],
			'automation:uri:' => [
				'type' => 'cerb-uri',
				'params' => [
					'automation' => null,
				]
			],
			'automation:inputs:' => [
				'type' => 'automation-inputs'
			],
		];
	}
	
	function chart($prefix='', $as_patterns=false) : array {
		$suggestions = [
			$prefix => [
				'axis:',
				'color:',
				'data:',
				'grid:',
				'legend:',
				'tooltip:'
			],
			$prefix.'axis:' => [
				'rotated@bool: yes',
				'x:',
				'y:',
				'y2:'
			],
			$prefix.'axis:x:' => [
				'categories@list:',
				'label:',
				'tick:',
				'type:'
			],
			$prefix.'axis:x:tick:' => [
				'format:',
				'fit@bool: no',
				'multiline@bool: no',
				'rotate: -90'
			],
			$prefix.'axis:x:tick:format:' => [
				'date:',
				'duration:',
				'number:'
			],
			$prefix.'axis:x:tick:format:date:' => [
				'pattern:'
			],
			$prefix.'axis:x:tick:format:date:pattern:' => [
				[
					'caption' => '(choose date format)',
					'interaction' => 'ai.cerb.automationBuilder.autocomplete.d3TimeFormat',
					'interaction_params' => ''
				]
			],
			$prefix.'axis:x:tick:format:duration:' => [
				'precision@int: 2',
				'unit:'
			],
			$prefix.'axis:x:tick:format:duration:precision:' => [
				'2'
			],
			$prefix.'axis:x:tick:format:duration:unit:' => [
				'milliseconds',
				'seconds',
				'minutes',
			],
			$prefix.'axis:x:tick:format:number:' => [
				'pattern:'
			],
			$prefix.'axis:x:tick:format:number:pattern:' => [
				[
					'caption' => '(choose number format)',
					'interaction' => 'ai.cerb.automationBuilder.autocomplete.d3Format',
					'interaction_params' => ''
				]
			],
			$prefix.'axis:x:type:' => [
				'category',
				'linear',
				'timeseries'
			],
			$prefix.'axis:y:' => [
				'label:',
				'tick:',
				'type:'
			],
			$prefix.'axis:y:tick:' => [
				'format:',
				'fit@bool: no',
				'multiline@bool: no',
				'rotate: -90'
			],
			$prefix.'axis:y:tick:format:' => [
				'date:',
				'duration:',
				'number:'
			],
			$prefix.'axis:y:tick:format:date:' => [
				'pattern:'
			],
			$prefix.'axis:y:tick:format:date:pattern:' => [
				[
					'caption' => '(choose date format)',
					'interaction' => 'ai.cerb.automationBuilder.autocomplete.d3TimeFormat',
					'interaction_params' => ''
				]
			],
			$prefix.'axis:y:tick:format:duration:' => [
				'precision@int: 2',
				'unit:'
			],
			$prefix.'axis:y:tick:format:duration:precision:' => [
				'2'
			],
			$prefix.'axis:y:tick:format:duration:unit:' => [
				'milliseconds',
				'seconds',
				'minutes',
			],
			$prefix.'axis:y:tick:format:number:' => [
				'pattern:'
			],
			$prefix.'axis:y:tick:format:number:pattern:' => [
				[
					'caption' => '(choose number format)',
					'interaction' => 'ai.cerb.automationBuilder.autocomplete.d3Format',
					'interaction_params' => ''
				]
			],
			$prefix.'axis:y:type:' => [
				'category',
				'linear',
				'timeseries'
			],
			$prefix.'axis:y2:' => [
				'label:',
				'tick:',
				'type:'
			],
			$prefix.'axis:y2:tick:' => [
				'format:',
				'fit@bool: no',
				'multiline@bool: no',
				'rotate: -90'
			],
			$prefix.'axis:y2:tick:format:' => [
				'date:',
				'duration:',
				'number:'
			],
			$prefix.'axis:y2:tick:format:date:' => [
				'pattern:'
			],
			$prefix.'axis:y2:tick:format:date:pattern:' => [
				[
					'caption' => '(choose date format)',
					'interaction' => 'ai.cerb.automationBuilder.autocomplete.d3TimeFormat',
					'interaction_params' => ''
				]
			],
			$prefix.'axis:y2:tick:format:duration:' => [
				'precision@int: 2',
				'unit:'
			],
			$prefix.'axis:y2:tick:format:duration:precision:' => [
				'2'
			],
			$prefix.'axis:y2:tick:format:duration:unit:' => [
				'milliseconds',
				'seconds',
				'minutes',
			],
			$prefix.'axis:y2:tick:format:number:' => [
				'pattern:'
			],
			$prefix.'axis:y2:tick:format:number:pattern:' => [
				[
					'caption' => '(choose number format)',
					'interaction' => 'ai.cerb.automationBuilder.autocomplete.d3Format',
					'interaction_params' => ''
				]
			],
			$prefix.'axis:y2:type:' => [
				'category',
				'linear',
				'timeseries'
			],
			
			$prefix.'color:' => [
				'patterns:',
			],
			$prefix.'color:patterns:' => self::colors(),
			
			$prefix.'data:' => [
				'series:',
				'stacks:',
				'type:'
			],
			$prefix.'data:series:' => [
				'dataset_name:'
			],
			$prefix.'data:stacks:' => [
				'0@csv: series0, series1'
			],
			$prefix.'data:type:' => [
				'area',
				'area-spline',
				'area-step',
				'bar',
				'donut',
				'gauge',
				'line',
				'pie',
				'scatter',
				'spline',
				'step',
			],
			
			$prefix.'grid:' => [
				'x:',
				'y:',
			],
			$prefix.'grid:x:' => [
				'lines:',
			],
			$prefix.'grid:x:lines:' => [
				'0:',
			],
			$prefix.'grid:y:' => [
				'lines:',
			],
			$prefix.'grid:y:lines:' => [
				'0:',
			],
			
			$prefix.'legend:' => [
				'show@bool: yes',
				'style:',
			],
			$prefix.'legend:show:' => [
				'yes',
				'no',
			],
			$prefix.'legend:style:' => [
				'compact:',
				'table:',
			],
			$prefix.'legend:style:table:' => [
				'data@bool: yes',
				'stats@csv: sum, avg, max, min',
			],
			
			$prefix.'tooltip:' => [
				'grouped@bool: yes',
				'show@bool: yes',
				'ratios@bool: yes',
			],
			$prefix.'tooltip:grouped:' => [
				'yes',
				'no',
			],
			$prefix.'tooltip:show:' => [
				'yes',
				'no',
			],
			
			'*' => [
				$prefix.'data:series:(.*?):y_axis:' => [
					'y',
					'y2',
				],
				$prefix.'data:series:(.*?):y_type:' => [
					'area',
					'area-spline',
					'area-step',
					'bar',
					'donut',
					'gauge',
					'line',
					'pie',
					'scatter',
					'spline',
					'step',
				],
				$prefix.'data:series:(.*?):' => [
					'name:',
					'color_pattern:',
					'x_key:',
					'y_axis:',
					'y_type:'
				],
				
				$prefix.'grid:(x|y):lines:(.*?):position:' => [
					'start',
					'end',
				],
				$prefix.'grid:(x|y):lines:(.*?):' => [
					'position:',
					'text:',
					'value:',
				],
			]
		];
		
		// If we have a wildcard prefix, flatten the list
		if($as_patterns) {
			$suggestions += $suggestions['*'];
			unset($suggestions['*']);
		}
		
		return $suggestions;
	}
	
	function colors() : array {
		return [
			[
				'caption' => 'category10:',
				'snippet' => "\${1:category10}@csv: #1f77b4, #ff7f0e, #2ca02c, #d62728, #9467bd, #8c564b, #e377c2, #7f7f7f, #bcbd22, #17becf",
			],
			[
				'caption' => 'rainbow6:',
				'snippet' => "\${1:rainbow6}@csv: #6e40aa, #ee4395, #ff8c38, #aff05b, #28ea8d, #2f96e0",
			],
			[
				'caption' => 'rainbow12:',
				'snippet' => "\${1:rainbow12}@csv: #6e40aa, #b83cb0, #f6478d, #ff6956, #f59f30, #c4d93e, #83f557, #38f17a, #19d3b5, #29a0dd, #5069d9, #6e40aa",
			],
			[
				'caption' => 'blues5:',
				'snippet' => "\${1:blues5}@csv: #08519c, #3182bd, #6baed6, #bdd7e7, #eff3ff",
			],
			[
				'caption' => 'blues9:',
				'snippet' => "\${1:blues9}@csv: #08306b, #08519c, #2171b5, #4292c6, #6baed6, #9ecae1, #c6dbef, #deebf7, #f7fbff",
			],
			[
				'caption' => 'reds5:',
				'snippet' => "\${1:reds5}@csv: #a50f15, #de2d26, #fb6a4a, #fcae91, #fee5d9",
			],
			[
				'caption' => 'reds9:',
				'snippet' => "\${1:reds9}@csv: #67000d, #a50f15, #cb181d, #ef3b2c, #fb6a4a, #fc9272, #fcbba1, #fee0d2, #fff5f0",
			],
			[
				'caption' => 'greens5:',
				'snippet' => "\${1:greens5}@csv: #006d2c, #31a354, #74c476, #bae4b3, #edf8e9",
			],
			[
				'caption' => 'greens9:',
				'snippet' => "\${1:greens9}@csv: #00441b, #006d2c, #238b45, #41ab5d, #74c476, #a1d99b, #c7e9c0, #e5f5e0, #f7fcf5",
			],
			[
				'caption' => 'grays5:',
				'snippet' => "\${1:grays5}@csv: #252525, #636363, #969696, #cccccc, #f7f7f7",
			],
			[
				'caption' => 'grays9:',
				'snippet' => "\${1:grays9}@csv: #ffffff, #f0f0f0, #d9d9d9, #bdbdbd, #969696, #737373, #525252, #252525, #000000",
			],
		];
	}
	
	function dataset($prefix='') : array {
		return [
			$prefix => [
				[
					'caption' => 'automation:',
					'snippet' => "automation/\${1:series0}:"
				],
				[
					'caption' => 'dataQuery:',
					'snippet' => "dataQuery/\${1:series0}:"
				],
				[
					'caption' => 'manual:',
					'snippet' => "manual/\${1:series0}:"
				]
			],
			
			$prefix.'automation:' => [
				[
					'caption' => 'uri:',
					'snippet' => "uri: cerb:automation:\${1:name}"
				],
				'inputs:'
			],
			$prefix.'automation:uri:' => [
				'type' => 'cerb-uri',
				'params' => [
					'automation' => [
						'triggers' => [
							'cerb.trigger.ui.chart.data'
						]
					]
				]
			],
			$prefix.'automation:inputs:' => [
				'type' => 'automation-inputs'
			],
			
			$prefix.'dataQuery:' => [
				[
					'caption' => 'query:',
					'snippet' => "query@text:\n  "
				],
				[
					'caption' => 'query_params:',
					'snippet' => "query_params:\n  \${1:key}: \${2:value}"
				],
				'cache_secs: 300',
				[
					'caption' => 'key_map:',
					'snippet' => "key_map:\n  \${1:key}: \${2:newKey}"
				],
				[
					'caption' => 'key_map@csv:',
					'snippet' => "key_map@csv: \${1:oldKey1}, \${2:newKey1}, oldKey2, newKey2"
				],
			],
			
			$prefix.'manual:' => [
				[
					'caption' => 'data:',
					'snippet' => "data:\n  ",
				]
			],
			$prefix.'manual:data:' => [
				'series_name@csv: 1,2,3'
			]
		];
	}
	
	function snippetPrompt() : array {
		return [
			'' => [
				[
					'caption' => 'checkbox:',
					'snippet' => "checkbox/\${1:name}:\n  label: \${2:Checkbox:}\n  default@bool: no\n",
				],
				[
					'caption' => 'picklist:',
					'snippet' => "picklist/\${1:name}:\n  label: \${2:Picklist:}\n  default: one\n  params:\n    options@list:\n      one\n      two\n      three\n",
				],
				[
					'caption' => 'text:',
					'snippet' => "text/\${1:name}:\n  label: \${2:Text:}\n  params:\n    multiple@bool: no\n",
				],
			],
			'checkbox:' => [
				'label:',
				'default:',
				'required@bool: yes',
			],
			'picklist:' => [
				'label:',
				'params:',
				'default:',
				'required@bool: yes',
			],
			'picklist:params:' => [
				[
					'caption' => 'options:',
					'snippet' => "options@list:\n  one\n  two\n  three\n",
				]
			],
			'text:' => [
				'label:',
				'params:',
				'default:',
				'required@bool: yes',
			],
			'text:params:' => [
				'multiple@bool: no',
			],
		];
	}
	
	function bucketRouting(?Model_Group $group=null) : array {
		$group_names = DAO_Group::getNames();
		$worker_names = array_flip(DAO_Worker::getMentions());
		
		if($group instanceof Model_Group) {
			$bucket_names = array_column(DAO_Bucket::getByGroup($group->id), 'name');
			$worker_names = array_filter(
				array_map(fn($member) => $worker_names[$member->id] ?? null, $group->getMembers())
			);
		} else {
			$bucket_names = DAO_Bucket::getNames();
		}
		
		return [
			'' => [
				[
					'caption' => 'rule:',
					'snippet' => "rule/\${1:name}:\n  if:\n    \n  then:\n    "
				]
			],
			'rule:' => [
				[
					'caption' => 'if:',
					'snippet' => 'if:'
				],
				'then:'
			],
			'rule:if:' => [
				[
					'caption' => 'body:',
					'snippet' => "body: \${1:*some text*}"
				],
				'header:',
				[
					'caption' => 'recipients:',
					'snippet' => 'recipients: support@*, team@*'
				],
				[
					'caption' => 'recipients@list:',
					'snippet' => "recipients@list:\n  support@*\n  team@*\n"
				],
				[
					'caption' => 'script:',
					'snippet' => 'script:'
				],
				[
					'caption' => 'sender_email:',
					'snippet' => 'sender_email: customer@example.com, boss@cerb.example'
				],
				[
					'caption' => 'sender_email@list:',
					'snippet' => "sender_email@list:\n  customer@example.com\n  boss@example.com\n"
				],
				[
					'caption' => 'spam_score:',
					'snippet' => "spam_score: \${1:>=80%}"
				],
				[
					'caption' => 'subject:',
					'snippet' => "subject: \${1:*some text*}"
				],
			],
			'rule:if:header:' => [
				[
					'caption' => 'x-example:',
					'snippet' => "x-example: \${1:*some text*}"
				],
			],
			'rule:then:' => [
				[
					'caption' => 'bucket:',
					'snippet' => 'bucket:'
				],
				[
					'caption' => 'comment:',
					'snippet' => "comment@text:\n  This is a comment."
				],
				[
					'caption' => 'group:',
					'snippet' => 'group:'
				],
				[
					'caption' => 'importance:',
					'snippet' => 'importance: 50'
				],
				[
					'caption' => 'owner:',
					'snippet' => 'owner:'
				],
				[
					'caption' => 'watchers:',
					'snippet' => 'watchers@csv:'
				],
			],
			'rule:then:bucket:' => array_values($bucket_names),
			'rule:then:group:' => array_values($group_names),
			'rule:then:importance:' => [
				'50',
			],
			'rule:then:owner:' => array_values($worker_names),
			'rule:then:watchers:' => array_values($worker_names),
		];
	}
	
	function toolbar() {
		return [
			'' => [
				[
					'caption' => 'interaction:',
					'snippet' => "interaction/\${1:name}:"
				],
				[
					'caption' => 'menu:',
					'snippet' => "menu/\${1:name}:"
				]
			],
			'*' => [
				'(.*):?interaction:' => [
					'after:',
					[
						'caption' => 'uri:',
						'snippet' => "uri: cerb:automation:\${1:}"
					],
					'label:',
					'icon:',
					'icon_at:',
					'keyboard:',
					'tooltip:',
					[
						'caption' => 'hidden:',
						'snippet' => "hidden@bool: \${1:yes}"
					],
					[
						'caption' => 'badge:',
						'snippet' => 'badge: 123'
					],
					[
						'caption' => 'class:',
						'snippet' => 'class: action-always-show'
					],
					'inputs:'
				],
				'(.*):?interaction:hidden:' => [
					'yes',
					'no',
				],
				'(.*):?interaction:icon:' => [
					'type' => 'icon'
				],
				'(.*):?interaction:icon_at:' => [
					'start',
					'end',
				],
				'(.*):?interaction:inputs:' => [
					'type' => 'automation-inputs'
				],
				'(.*):?interaction:toolbar:' => [
					'k',
					'ctrl+k',
					'meta+k',
					'shift+k',
				],
				'(.*):?interaction:uri:' => [
					'type' => 'cerb-uri',
					'params' => [
						'automation' => [
							'triggers' => [
								'cerb.trigger.interaction.worker',
								'cerb.trigger.interaction.worker.agent'
							]
						]
					]
				],
				'(.*):?menu:' => [
					'label:',
					[
						'caption' => 'hidden:',
						'snippet' => "hidden@bool: \${1:yes}"
					],
					'icon:',
					'icon_at:',
					'tooltip:',
					'items:'
				],
				'(.*):?menu:icon:' => [
					'type' => 'icon'
				],
				'(.*):?menu:items:' => [
					[
						'caption' => 'interaction:',
						'snippet' => "interaction/\${1:name}:"
					],
					[
						'caption' => 'menu:',
						'snippet' => "menu/\${1:name}:"
					]
				],
			]
		];
	}
	
	function portalInteractionWebsite() {
		return [
			'' => [
				'layout:',
				'security:',
			],
			
			'layout:' => [
				'badge:',
				'header:',
				'meta:',
				'page:',
			],
			'layout:badge:' => [
				'interaction:'
			],
			'layout:badge:interaction:' => [
				'interaction_name',
			],
			'layout:header:' => [
				'logo:',
				'navbar:',
			],
			'layout:header:logo:' => [
				'text:',
				'image:',
			],
			'layout:header:logo:image:' => [
				[
					'caption' => 'uri:',
					'snippet' => 'uri:',
					'score' => 2000,
				],
			],
			'layout:header:logo:image:uri:' => [
				'type' => 'cerb-uri',
				'params' => [
					'resource' => [
						'types' => [
							ResourceType_PortalImage::ID,
						]
					]
				]
			],
			'layout:header:navbar:' => [
				[
					'caption' => 'link:',
					'snippet' => "link/\${1:name}:\n  label: \${2:Label}\n  href: \${3:https://example.com}\n",
				]
			],
			'layout:header:navbar:link:' => [
				[
					'caption' => 'label:',
					'snippet' => 'label:',
					'score' => 1999,
				],
				[
					'caption' => 'href:',
					'snippet' => 'href:',
					'score' => 2000,
				],
				'class:',
			],
			'layout:header:navbar:link:class:' => [
				'cerb-link-button',
			],
			'layout:header:navbar:href:' => [
				[
					'caption' => '(External URL)',
					'snippet' => "\${1:https://example.com/}",
				],
				[
					'caption' => '(Relative path)',
					'snippet' => "\${1:/relative/path}",
				],
			],
				
			'layout:meta:' => [
				'favicon:',
				'title:',
			],
			'layout:meta:favicon:' => [
				'uri:',
			],
			'layout:meta:favicon:uri:' => [
				'type' => 'cerb-uri',
				'params' => [
					'resource' => [
						'types' => [
							ResourceType_PortalImage::ID,
						]
					]
				]
			],
			
			'layout:page:' => [
				'interaction:'
			],
			'layout:page:interaction:' => [
				'interaction_name',
			],
			
			'security:' => [
				'contentSecurityPolicy:',
				'imageRequests:',
			],
			'security:contentSecurityPolicy:' => [
				[
					'caption' => 'imageHosts:',
					'snippet' => "imageHosts@list:\n\thttps://example.com",
				],
			],
			'security:imageRequests:' => [
				'secret:',
			],
		];
	}
}

class _CerbApplication_KataSchemas {
	/**
	 * `agent.config_kata` -- what an AI worker contributes to any turn that runs as it.
	 *
	 * The blocks an agent contributes (`commands:`, `terminal:`, `mounts:`, `tools:`) are DELIBERATELY the same
	 * grammar as `llm.agent: inputs:` in automation(). An author who has written one has written the other, the
	 * KATA editor's existing completions apply, and the node can merge the two without translating between them.
	 *
	 * A `tools:` entry is keyed `<agent_tool record>[/<alias>]`. The record holds what the tool IS -- the name
	 * the model calls, its description, its parameters, its transcript wording -- and the entry holds only what
	 * is true of THIS mount: `params:` that fix an argument the model is then never offered, plus optional
	 * presentation overrides. The alias is what makes the same record mountable twice, restricted differently,
	 * which a per-record setting could not express.
	 *
	 * Keeping the record name as the key BASE is deliberate: the KATA editor can resolve which record an entry
	 * refers to from the path alone, so it can offer that record's own parameters without evaluating the body.
	 *
	 * What an entry MAY carry is presentation: `description` (what the model reads -- the automation's own is the
	 * default), `icon` and `labels` (how the call paints in a transcript), and `disabled`. Those otherwise have to
	 * be re-authored in every interaction that uses the tool. The tool NAME is the key itself (`automation/
	 * web-search:`), so renaming needs no field.
	 *
	 * Wrapping a tool in an `agent_tool` record is the direction this points -- define "Web Search" once with its
	 * presentation and its approval/guardrail policy, then reference it per surface with an optional override.
	 * This grammar is the shape that record would take a reference to.
	 *
	 * `components:` is an attributePatterns block rather than a fixed key list because the surface catalog is
	 * `Cerb\Agent\Pane\Components` -- a new pane component must not need a schema edit to be configurable.
	 *
	 * AUTHORING A COMPONENT BLOCK IS THE OPT-IN; `disabled@bool: yes` is how you turn one off without losing
	 * what you wrote. The UI builder can't comment a block out the way a hand author would, so "off" has to be
	 * a value rather than an absence -- otherwise switching a surface off would throw away its prompt, tools,
	 * and model query. Same polarity as `is_disabled` everywhere else in Cerb, and as `disabled@bool:` on a
	 * tool.
	 */
	function agent() : string {
		return <<< EOD
    &agentCommands:
      types:
        object:
          attributes:
            command:
              multiple@bool: yes
              types:
                object:
    &agentTerminal:
      types:
        object:
          attributes:
            cerb:
              types:
                object:
                  attributePatterns:
                    pattern/namespace:
                      match: *
                      attributes:
                        types:
                          bool:
                          object:
    &agentMounts:
      types:
        object:
          attributePatterns:
            pattern/filesystem:
              match: *
              attributes:
                types:
                  object:
                    attributes:
                      at:
                        types:
                          string:
                      create:
                        types:
                          bool:
                      filesystem:
                        types:
                          string:
                      mode:
                        types:
                          string:
    &agentTools:
      types:
        object:
          attributePatterns:
            pattern/agent_tool:
              match: *
              attributes:
                types:
                  object:
                    attributes:
                      description:
                        types:
                          string:
                      disabled:
                        types:
                          bool:
                      icon:
                        types:
                          string:
                      labels:
                        types:
                          object:
                            attributes:
                              active:
                                types:
                                  string:
                              summary:
                                types:
                                  string:
          attributes:
            automation:
              multiple@bool: yes
              types:
                object:
                  attributes:
                    description:
                      types:
                        string:
                    disabled:
                      types:
                        bool:
                    icon:
                      types:
                        string:
                    labels:
                      types:
                        object:
                          attributes:
                            active:
                              types:
                                string:
                            summary:
                              types:
                                string:
                    uri:
                      types:
                        string:
    schema:
      attributes:
        automation:
          types:
            string:
        commands@ref: agentCommands
        components:
          types:
            object:
              attributePatterns:
                pattern/component:
                  match: *
                  attributes:
                    types:
                      object:
                        attributes:
                          automation:
                            types:
                              string:
                          commands@ref: agentCommands
                          description:
                            types:
                              string:
                          disabled:
                            types:
                              bool:
                          models_query:
                            types:
                              string:
                          mounts@ref: agentMounts
                          system_prompt:
                            types:
                              string:
                          terminal@ref: agentTerminal
                          tools@ref: agentTools
        models_query:
          types:
            string:
        mounts@ref: agentMounts
        system_prompt:
          types:
            string:
        terminal@ref: agentTerminal
        tools@ref: agentTools
    EOD;
	}
	
	function automation() : string {
		return <<< EOD
    definitions:
      inputs:
        types:
          object:
            # Each name becomes `inputs.<name>`, read back as `{{inputs.<name>}}` — so it has to be a name
            # Twig can lex. `{{inputs.a-b}}` is the subtraction `inputs.a - b` and renders 0 with no error.
            nameFormat: variable
            attributes:
              array:
                multiple@bool: yes
                types:
                  object:
                    attributes:
                      default:
                        types:
                          list:
                      description:
                        types:
                          string:
                      required:
                        types:
                          bool:
                      snippet:
                        types:
                          list:
                          string:
              record:
                multiple@bool: yes
                types:
                  object:
                    attributes:
                      default:
                        types:
                          number:
                      description:
                        types:
                          string:
                      expand:
                        types:
                          string:
                      record_type:
                        types:
                          string:
                      required:
                        types:
                          bool:
                      snippet:
                        types:
                          list:
                          string:
              records:
                multiple@bool: yes
                types:
                  object:
                    attributes:
                      default:
                        types:
                          # [TODO] list of type number
                          list:
                      description:
                        types:
                          string:
                      expand:
                        types:
                          string:
                      record_type:
                        types:
                          string:
                      required:
                        types:
                          bool:
                      snippet:
                        types:
                          list:
                          string:
              text:
                multiple@bool: yes
                types:
                  object:
                    attributes:
                      allowed_values:
                        types:
                          list:
                      default:
                        types:
                          string:
                      description:
                        types:
                          string:
                      required:
                        types:
                          bool:
                      snippet:
                        types:
                          list:
                          string:
                      type_options:
                        types:
                          list:
                      type:
                        types:
                          string:      
      
      commands:
        types:
          object:
            attributes:
              await:
                multiple@bool: yes
                types:
                  list:
              
              api.command:
                multiple@bool: yes
                types:
                  object:
                    attributes:
                      inputs:
                        types:
                          object:
                            attributes:
                              name:
                                types:
                                  string:
                              params:
                                types:
                                  list:
                      output:
                        types:
                          string:
                      on_error:
                        ref: commands
                      on_success:
                        ref: commands
                      on_simulate:
                        ref: commands
              
              data.query:
                multiple@bool: yes
                types:
                  object:
                    attributes:
                      inputs:
                        types:
                          object:
                            attributes:
                              query:
                                types:
                                  string:
                              query_params:
                                types:
                                  list:
                      output:
                        types:
                          string:
                      on_error:
                        ref: commands
                      on_success:
                        ref: commands
                      on_simulate:
                        ref: commands
              
              decision:
                multiple@bool: yes
                types:
                  object:
                    attributes:
                      outcome:
                        multiple@bool: yes
                        types:
                          object:
                            attributes:
                              if:
                                types:
                                  bool:
                              then:
                                ref: commands
                      
              decrypt.pgp:
                multiple@bool: yes
                types:
                  object:
                    attributes:
                      inputs:
                        types:
                          object:
                            attributes:
                              message:
                                required@bool: yes
                                types:
                                  string:
                      output:
                        types:
                          string:
                      on_error:
                        ref: commands
                      on_success:
                        ref: commands
                      on_simulate:
                        ref: commands
              
              email.parse:
                multiple@bool: yes
                types:
                  object:
                    attributes:
                      inputs:
                        types:
                          object:
                            attributes:
                              message:
                                required@bool: yes
                                types:
                                  string:
                      output:
                        types:
                          string:
                      on_error:
                        ref: commands
                      on_success:
                        ref: commands
                      on_simulate:
                        ref: commands
              
              encrypt.pgp:
                multiple@bool: yes
                types:
                  object:
                    attributes:
                      inputs:
                        types:
                          object:
                            attributes:
                              message:
                                types:
                                  string:
                              public_keys:
                                types:
                                  object:
                                    attributes:
                                      ids:
                                        types:
                                          list:
                                      uri:
                                        types:
                                          string:
                      output:
                        types:
                          string:
                      on_error:
                        ref: commands
                      on_success:
                        ref: commands
                      on_simulate:
                        ref: commands
              
              error:
                multiple@bool: yes
                types:
                  list:
              
              file.read:
                multiple@bool: yes
                types:
                  object:
                    attributes:
                      inputs:
                        types:
                          object:
                            attributes:
                              extract:
                                types:
                                  string:
                              filters:
                                types:
                                  list:
                              length:
                                types:
                                  number:
                              length_split:
                                types:
                                  string:
                              offset:
                                types:
                                  number:
                              password:
                                types:
                                  string:
                              uri:
                                types:
                                  string:
                      on_error:
                        ref: commands
                      on_simulate:
                        ref: commands
                      on_success:
                        ref: commands
                      output:
                        types:
                          string:
              
              file.write:
                multiple@bool: yes
                types:
                  object:
                    attributes:
                      inputs:
                        types:
                          object:
                            attributes:
                              as:
                                types:
                                  string:
                              content:
                                types:
                                  string:
                                  object:
                                    attributes:
                                      bytes:
                                        types:
                                          string:
                                      text:
                                        types:
                                          string:
                                      zip:
                                        types:
                                          object:
                                            attributes:
                                              files:
                                                types:
                                                  object:
                                                    attributes:
                                                      file:
                                                        multiple@bool: yes
                                                        types:
                                                          object:
                                                            attributes:
                                                              bytes:
                                                                types:
                                                                  string:
                                                              path:
                                                                types:
                                                                  string:
                                                              uri:
                                                                types:
                                                                  string:
                                              password:
                              expires:
                                types:
                                  string:
                              mime_type:
                                types:
                                  string:
                              name:
                                types:
                                  string:
                              uri:
                                types:
                                  string:
                      on_error:
                        ref: commands
                      on_simulate:
                        ref: commands
                      on_success:
                        ref: commands
                      output:
                        types:
                          string:
              
              function:
                multiple@bool: yes
                types:
                  object:
                    attributes:
                      inputs:
                        types:
                          list:
                      on_error:
                        ref: commands
                      on_simulate:
                        ref: commands
                      on_success:
                        ref: commands
                      output:
                        types:
                          string:
                      uri:
                        required@bool: yes
                        types:
                          string:
              
              http.request:
                multiple@bool: yes
                types:
                  object:
                    attributes:
                      inputs:
                        types:
                          object:
                            attributes:
                              authentication:
                                types:
                                  string:
                              body:
                                types:
                                  list:
                                  string:
                              headers:
                                types:
                                  list:
                                  string:
                              method:
                                types:
                                  string:
                              response:
                                types:
                                  object:
                                    attributes:
                                      resource:
                                        types:
                                          object:
                                            attributes:
                                              expires:
                                                types:
                                                  string:
                              timeout:
                                types:
                                  number:
                              url:
                                types:
                                  # [TODO] URL
                                  string:
                      on_error:
                        ref: commands
                      on_simulate:
                        ref: commands
                      on_success:
                        ref: commands
                      output:
                        types:
                          string:
              
              kata.parse:
                multiple@bool: yes
                types:
                  object:
                    attributes:
                      inputs:
                        types:
                          object:
                            attributes:
                              kata:
                                types:
                                  list:
                                  string:
                              dict:
                                types:
                                  list:
                              schema:
                                types:
                                  list:
                      on_error:
                        ref: commands
                      on_simulate:
                        ref: commands
                      on_success:
                        ref: commands
                      output:
                        types:
                          string:
                          
              llm.agent:
                multiple@bool: yes
                types:
                  object:
                    attributes:
                      inputs:
                        types:
                          object:
                            attributes:
                              agent:
                                types:
                                  string:
                              model:
                                types:
                                  object:
                                    attributePatterns:
                                      pattern/name:
                                        match: *
                                        attributes:
                                          types:
                                            list:
                              llm:
                                types:
                                  object:
                                    attributes:
                                      anthropic:
                                        types:
                                          list:
                                      aws_bedrock:
                                        types:
                                          list:
                                      docker:
                                        types:
                                          list:
                                      gemini:
                                        types:
                                          list:
                                      groq:
                                        types:
                                          list:
                                      huggingface:
                                        types:
                                          list:
                                      ollama:
                                        types:
                                          list:
                                      openai:
                                        types:
                                          list:
                                      together:
                                        types:
                                          list:
                              messages:
                                types:
                                  object:
                                    attributes:
                                      message:
                                        multiple@bool: yes
                                        types:
                                          object:
                                            attributes:
                                              content:
                                                types:
                                                  string:
                                              images:
                                                types:
                                                  object:
                                                    attributes:
                                                      image:
                                                        multiple@bool: yes
                                                        types:
                                                          object:
                                                            attributes:
                                                              data:
                                                                types:
                                                                  string:
                                                              mime_type:
                                                                types:
                                                                  string:
                                                              uri:
                                                                types:
                                                                  string:
                                              role:
                                                types:
                                                  string:
                              commands:
                                types:
                                  object:
                                    attributes:
                                      command:
                                        multiple@bool: yes
                                        types:
                                          object:
                              terminal:
                                types:
                                  object:
                                    attributes:
                                      cerb:
                                        types:
                                          object:
                                            attributePatterns:
                                              pattern/namespace:
                                                match: *
                                                attributes:
                                                  types:
                                                    bool:
                                                    object:
                              mounts:
                                types:
                                  object:
                                    attributePatterns:
                                      pattern/filesystem:
                                        match: *
                                        attributes:
                                          types:
                                            object:
                                              attributes:
                                                at:
                                                  types:
                                                    string:
                                                create:
                                                  types:
                                                    bool:
                                                filesystem:
                                                  types:
                                                    string:
                                                mode:
                                                  types:
                                                    string:
                              system_prompt:
                                types:
                                  string:
                              tools:
                                types:
                                  object:
                                    attributePatterns:
                                      pattern/agent_tool:
                                        match: *
                                        attributes:
                                          types:
                                            object:
                                              attributes:
                                                description:
                                                  types:
                                                    string:
                                                disabled:
                                                  types:
                                                    bool:
                                                icon:
                                                  types:
                                                    string:
                                                labels:
                                                  types:
                                                    object:
                                                      attributes:
                                                        active:
                                                          types:
                                                            string:
                                                        summary:
                                                          types:
                                                            string:
                                    attributes:
                                      automation:
                                        multiple@bool: yes
                                        types:
                                          object:
                                            attributes:
                                              disabled:
                                                types:
                                                  bool:
                                              icon:
                                                types:
                                                  string:
                                              labels:
                                                types:
                                                  object:
                                                    attributes:
                                                      active:
                                                        types:
                                                          string:
                                                      summary:
                                                        types:
                                                          string:
                                              params:
                                                types:
                                                  list:
                                              uri:
                                                types:
                                                  string:
                                      tool:
                                        multiple@bool: yes
                                        types:
                                          object:
                                            attributes:
                                              description:
                                                types:
                                                  string:
                                              disabled:
                                                types:
                                                  bool:
                                              icon:
                                                types:
                                                  string:
                                              labels:
                                                types:
                                                  object:
                                                    attributes:
                                                      active:
                                                        types:
                                                          string:
                                                      summary:
                                                        types:
                                                          string:
                                              parameters:
                                                types:
                                                  object:
                                                    attributes:
                                                      string:
                                                        multiple@bool: yes
                                                        types:
                                                          object:
                                                            attributes:
                                                              description:
                                                                types:
                                                                  string:
                                                              enum:
                                                                 types:
                                                                   list:
                                                              required:
                                                                types:
                                                                  bool:
                              session_id:
                                types:
                                  string:
                      on_error:
                        ref: commands
                      on_simulate:
                        ref: commands
                      on_success:
                        ref: commands
                      on_tool:
                        ref: commands
                      output:
                        types:
                          string:

              llm.router:
                multiple@bool: yes
                types:
                  object:
                    attributes:
                      inputs:
                        types:
                          object:
                            attributes:
                              models_query:
                                multiple@bool: yes
                                types:
                                  string:
                      output:
                        types:
                          string:
                      on_error:
                        ref: commands
                      on_success:
                        ref: commands

              llm.chat:
                multiple@bool: yes
                types:
                  object:
                    attributes:
                      inputs:
                        types:
                          object:
                            attributes:
                              llm:
                                types:
                                  object:
                                    attributes:
                                      anthropic:
                                        types:
                                          list:
                                      aws_bedrock:
                                        types:
                                          list:
                                      docker:
                                        types:
                                          list:
                                      gemini:
                                        types:
                                          list:
                                      groq:
                                        types:
                                          list:
                                      huggingface:
                                        types:
                                          list:
                                      ollama:
                                        types:
                                          list:
                                      openai:
                                        types:
                                          list:
                                      together:
                                        types:
                                          list:
                              messages:
                                types:
                                  object:
                                    attributes:
                                      message:
                                        multiple@bool: yes
                                        types:
                                          object:
                                            attributes:
                                              content:
                                                types:
                                                  string:
                                              images:
                                                types:
                                                  object:
                                                    attributes:
                                                      image:
                                                        multiple@bool: yes
                                                        types:
                                                          object:
                                                            attributes:
                                                              data:
                                                                types:
                                                                  string:
                                                              mime_type:
                                                                types:
                                                                  string:
                                                              uri:
                                                                types:
                                                                  string:
                                              role:
                                                types:
                                                  string:
                              model:
                                types:
                                  object:
                                    attributePatterns:
                                      pattern/name:
                                        match: *
                                        attributes:
                                          types:
                                            list:
                              system_prompt:
                                types:
                                  string:
                      on_error:
                        ref: commands
                      on_simulate:
                        ref: commands
                      on_success:
                        ref: commands
                      output:
                        types:
                          string:
              
              llm.embed:
                multiple@bool: yes
                types:
                  object:
                    attributes:
                      inputs:
                        types:
                          object:
                            attributes:
                              llm:
                                types:
                                  object:
                                    attributes:
                                      aws_bedrock:
                                        types:
                                          list:
                                      docker:
                                        types:
                                          list:
                                      gemini:
                                        types:
                                          list:
                                      huggingface:
                                        types:
                                          list:
                                      ollama:
                                        types:
                                          list:
                                      openai:
                                        types:
                                          list:
                                      pinecone:
                                        types:
                                          list:
                                      together:
                                        types:
                                          list:
                                      voyage:
                                        types:
                                          list:
                              texts:
                                types:
                                  list:
                      on_error:
                        ref: commands
                      on_simulate:
                        ref: commands
                      on_success:
                        ref: commands
                      output:
                        types:
                          string:
              
              log:
                multiple@bool: yes
                types:
                  object:
                    attributes:
                      message:
                        types:
                          string:
                  string:
              
              log.error:
                multiple@bool: yes
                types:
                  object:
                    attributes:
                      message:
                        types:
                          string:
                  string:
              
              log.warn:
                multiple@bool: yes
                types:
                  object:
                    attributes:
                      message:
                        types:
                          string:
                  string:
              
              outcome:
                multiple@bool: yes
                types:
                  object:
                    attributes:
                      if:
                        types:
                          bool:
                      then:
                        ref: commands
              
              metric.increment:
                multiple@bool: yes
                types:
                  object:
                    attributes:
                      inputs:
                        types:
                          object:
                            attributes:
                              dimensions:
                                types:
                                  any:
                              is_realtime:
                                types:
                                  bool:
                              metric_name:
                                types:
                                  string:
                              timestamp:
                                types:
                                  number:
                              values:
                                types:
                                  list:
                                  string:
                      output:
                        types:
                          string:
                      on_error:
                        ref: commands
                      on_success:
                        ref: commands
                      on_simulate:
                        ref: commands
              
              queue.pop:
                multiple@bool: yes
                types:
                  object:
                    attributes:
                      inputs:
                        types:
                          object:
                            attributes:
                              queue_name:
                                types:
                                  string:
                              job_id:
                                types:
                                  number:
                              limit:
                                types:
                                  number:
                      output:
                        types:
                          string:
                      on_error:
                        ref: commands
                      on_success:
                        ref: commands
                      on_simulate:
                        ref: commands
              
              queue.push:
                multiple@bool: yes
                types:
                  object:
                    attributes:
                      inputs:
                        types:
                          object:
                            attributes:
                              available_at:
                                types:
                                  string:
                              queue_name:
                                types:
                                  string:
                              job_id:
                                types:
                                  number:
                              messages:
                                types:
                                  list:
                      output:
                        types:
                          string:
                      on_error:
                        ref: commands
                      on_success:
                        ref: commands
                      on_simulate:
                        ref: commands
              
              record.create:
                multiple@bool: yes
                types:
                  object:
                    attributes:
                      inputs:
                        types:
                          object:
                            attributes:
                              disable_events:
                                types:
                                  bool:
                              expand:
                                types:
                                  string:
                              fields:
                                types:
                                  list:
                              record_type:
                                types:
                                  # [TODO] Record types
                                  string:
                      output:
                        types:
                          string:
                      on_error:
                        ref: commands
                      on_success:
                        ref: commands
                      on_simulate:
                        ref: commands
              
              record.delete:
                multiple@bool: yes
                types:
                  object:
                    attributes:
                      inputs:
                        types:
                          object:
                            attributes:
                              record_type:
                                types:
                                  string:
                              record_id:
                                types:
                                  number:
                      output:
                        types:
                          string:
                      on_error:
                        ref: commands
                      on_success:
                        ref: commands
                      on_simulate:
                        ref: commands
              
              record.get:
                multiple@bool: yes
                types:
                  object:
                    attributes:
                      inputs:
                        types:
                          object:
                            attributes:
                              record_expand:
                                types:
                                  string:
                              record_id:
                                types:
                                  number:
                              record_type:
                                types:
                                  string:
                      output:
                        types:
                          string:
                      on_error:
                        ref: commands
                      on_success:
                        ref: commands
                      on_simulate:
                        ref: commands
              
              record.search:
                multiple@bool: yes
                types:
                  object:
                    attributes:
                      inputs:
                        types:
                          object:
                            attributes:
                              record_expand:
                                types:
                                  string:
                              record_query:
                                types:
                                  string:
                              record_query_params:
                                types:
                                  list:
                              record_type:
                                types:
                                  string:
                              validation:
                                types:
                                  string:
                      output:
                        types:
                          string:
                      on_error:
                        ref: commands
                      on_success:
                        ref: commands
                      on_simulate:
                        ref: commands
              
              record.update:
                multiple@bool: yes
                types:
                  object:
                    attributes:
                      inputs:
                        types:
                          object:
                            attributes:
                              disable_events:
                                types:
                                  bool:
                              expand:
                                types:
                                  string:
                              fields:
                                types:
                                  # [TODO] Dependent on record_type
                                  list:
                              record_id:
                                types:
                                  number:
                              record_type:
                                types:
                                  string:
                      output:
                        types:
                          string:
                      on_error:
                        ref: commands
                      on_success:
                        ref: commands
                      on_simulate:
                        ref: commands
                    
              record.upsert:
                multiple@bool: yes
                types:
                  object:
                    attributes:
                      inputs:
                        types:
                          object:
                            attributes:
                              disable_events:
                                types:
                                  bool:
                              fields:
                                types:
                                  list:
                              record_query:
                                types:
                                  string:
                              record_query_params:
                                types:
                                  list:
                              record_type:
                                types:
                                  string:
                      output:
                        types:
                          string:
                      on_error:
                        ref: commands
                      on_success:
                        ref: commands
                      on_simulate:
                        ref: commands

              records.update:
                multiple@bool: yes
                types:
                  object:
                    attributes:
                      inputs:
                        types:
                          object:
                            attributes:
                              disable_events:
                                types:
                                  bool:
                              fields:
                                types:
                                  list:
                              record_ids:
                                types:
                                  list:
                              record_type:
                                types:
                                  string:
                      output:
                        types:
                          string:
                      on_error:
                        ref: commands
                      on_success:
                        ref: commands
                      on_simulate:
                        ref: commands
              
              repeat:
                multiple@bool: yes
                types:
                  object:
                    attributes:
                      as:
                        types:
                          string:
                      do:
                        ref: commands
                      each:
                        types:
                          list:
              
              return:
                multiple@bool: yes
                types:
                  list:
              
              set:
                multiple@bool: yes
                types:
                  list:
              
              simulate.error:
                multiple@bool: yes
                types:
                  list:
              
              simulate.success:
                multiple@bool: yes
                types:
                  list:
              
              storage.delete:
                multiple@bool: yes
                types:
                  object:
                    attributes:
                      inputs:
                        types:
                          object:
                            attributes:
                              key:
                                required@bool: yes
                                types:
                                  string:
                      output:
                        types:
                          string:
                      on_error:
                        ref: commands
                      on_success:
                        ref: commands
                      on_simulate:
                        ref: commands
              
              storage.get:
                multiple@bool: yes
                types:
                  object:
                    attributes:
                      inputs:
                        types:
                          object:
                            attributes:
                              key:
                                types:
                                  string:
                              default:
                                types:
                                  list:
                                  string:
                      output:
                        types:
                          string:
                      on_error:
                        ref: commands
                      on_success:
                        ref: commands
                      on_simulate:
                        ref: commands
              
              storage.set:
                multiple@bool: yes
                types:
                  object:
                    attributes:
                      inputs:
                        types:
                          object:
                            attributes:
                              key:
                                types:
                                  string:
                              expires:
                                types:
                                  string:
                              value:
                                types:
                                  list:
                                  string:
                      output:
                        types:
                          string:
                      on_error:
                        ref: commands
                      on_success:
                        ref: commands
                      on_simulate:
                        ref: commands
              
              tool.return:
                multiple@bool: yes
                types:
                  list:

              var.expand:
                multiple@bool: yes
                types:
                  object:
                    attributes:
                      inputs:
                        types:
                          object:
                            attributes:
                              key:
                                types:
                                  string:
                              paths:
                                required@bool: yes
                                types:
                                  list:
                                  string:
                      output:
                        types:
                          string:
                      on_error:
                        ref: commands
                      on_success:
                        ref: commands
                      on_simulate:
                        ref: commands
              
              var.push:
                multiple@bool: yes
                types:
                  object:
                    attributes:
                      inputs:
                        types:
                          object:
                            attributes:
                              key:
                                types:
                                  string:
                              value:
                                types:
                                  list:
                                  string:
                      output:
                        types:
                          string:
                      on_error:
                        ref: commands
                      on_success:
                        ref: commands
                      on_simulate:
                        ref: commands
              
              var.set:
                multiple@bool: yes
                types:
                  object:
                    attributes:
                      inputs:
                        types:
                          object:
                            attributes:
                              key:
                                required@bool: yes
                                types:
                                  string:
                              delimiter:
                                types:
                                  string:
                              value:
                                required@bool: yes
                                types:
                                  list:
                                  string:
                      output:
                        types:
                          string:
                      on_error:
                        ref: commands
                      on_success:
                        ref: commands
                      on_simulate:
                        ref: commands
              
              var.unset:
                multiple@bool: yes
                types:
                  object:
                    attributes:
                      inputs:
                        types:
                          object:
                            attributes:
                              key:
                                types:
                                  list:
                                  string:
                      output:
                        types:
                          string:
                      on_error:
                        ref: commands
                      on_success:
                        ref: commands
                      on_simulate:
                        ref: commands
              
              while:
                multiple@bool: yes
                types:
                  object:
                    attributes:
                      if:
                        types:
                          bool:
                      do:
                        ref: commands
        
    schema:
      attributes:
        inputs:
          ref: inputs
        start:
          required@bool: yes
          ref: commands
    EOD;
	}
	
	function automationEvent() : string {
		return <<< EOD
    schema:
      attributes:
        automation:
          multiple@bool: yes
          types:
            object:
              attributes:
                uri:
                  required@bool: yes
                  types:
                    # [TODO] Cerb Record URI of type automation
                    string:
                disabled:
                  types:
                    bool:
                inputs:
                  types:
                    list:
        
        # [TODO] Remove this in 11.0+
        behavior:
          multiple@bool: yes
          types:
            object:
              attributes:
                uri:
                  required@bool: yes
                  types:
                    string:
                disabled:
                  types:
                    bool:
                inputs:
                  types:
                    list:
    EOD;
	}
	
	function automationPolicy() : string {
		return <<< EOD
    &policyRule:
      types:
        object:
          attributes@ref:
            allow:
              multiple@bool: yes
              types:
                bool:
            deny:
              multiple@bool: yes
              types:
                bool:

    schema:
      attributes:
        callers:
          types:
            object:
              attributePatterns:
                pattern/caller:
                  match: *
                  attributes@ref: policyRule
        
        commands:
          types:
            object:
              attributes:
                all@ref: policyRule
                api.command@ref: policyRule
                data.query@ref: policyRule
                decrypt.pgp@ref: policyRule
                email.parse@ref: policyRule
                encrypt.pgp@ref: policyRule
                file.read@ref: policyRule
                file.write@ref: policyRule
                function@ref: policyRule
                http.request@ref: policyRule
                llm.agent@ref: policyRule
                llm.chat@ref: policyRule
                llm.embed@ref: policyRule
                llm.router@ref: policyRule
                metric.increment@ref: policyRule
                queue.pop@ref: policyRule
                queue.push@ref: policyRule
                record.create@ref: policyRule
                record.delete@ref: policyRule
                record.get@ref: policyRule
                record.search@ref: policyRule
                record.update@ref: policyRule
                record.upsert@ref: policyRule
                records.update@ref: policyRule
                storage.delete@ref: policyRule
                storage.get@ref: policyRule
                storage.set@ref: policyRule

        settings:
          types:
            object:
              attributes:
                time_limit_ms:
                  types:
                    number:
    EOD;		
	}
	
	function bucketRouting() : string {
		return <<< EOD
    schema:
      attributes:
        rule:
          multiple@bool: yes
          types:
            object:
              attributes:
                if:
                  multiple@bool: yes
                  types:
                    object:
                      attributes:
                        body:
                          multiple@bool: yes
                          types:
                            list:
                            string:
                        header:
                          multiple@bool: yes
                          types:
                            list:
                        recipients:
                          multiple@bool: yes
                          types:
                            list:
                            string:
                        script:
                          multiple@bool: yes
                          types:
                            string:
                        sender_email:
                          multiple@bool: yes
                          types:
                            list:
                            string:
                        spam_score:
                          multiple@bool: yes
                          types:
                            string:
                        subject:
                          multiple@bool: yes
                          types:
                            list:
                            string:
                then:
                  required@bool: yes
                  multiple@bool: no
                  types:
                    object:
                      attributes:
                        bucket:
                          multiple@bool: no
                          types:
                            string:
                        comment:
                          multiple@bool: no
                          types:
                            string:
                        group:
                          multiple@bool: no
                          types:
                            string:
                        importance:
                          multiple@bool: no
                          types:
                            number:
                        owner:
                          multiple@bool: no
                          types:
                            list:
                            string:
                        watchers:
                          multiple@bool: no
                          types:
                            list:
                            string:
    EOD;
	}
	
	function dashboardPrompts() : string {
		return <<< EOD
    &label:
      required@bool: yes
      types:
        string:
    
    schema:
      nameFormat: variable
      attributes:
        chooser:
          multiple@bool: yes
          types:
            object:
              attributes:
                label@ref: label
                default:
                  types:
                    list:
                    string:
                params:
                  types:
                    object:
                      attributes:
                        context:
                          types:
                            string:
                        query:
                          types:
                            string:
                        single:
                          types:
                            bit:
                            bool:
        
        date_range:
          multiple@bool: yes
          types:
            object:
              attributes:
                label@ref: label
                default:
                  types:
                    string:
                params:
                  types:
                    object:
                      attributes:
                        presets:
                          types:
                            # [TODO] attributePatterns (* -> query)
                            list:
        
        picklist:
          multiple@bool: yes
          types:
            object:
              attributes:
                label@ref: label
                default:
                  types:
                    list:
                    string:
                params:
                  types:
                    object:
                      attributes:
                        multiple:
                          types:
                            bool:
                        options:
                          required@bool: yes
                          types:
                            list:
        
        text:
          multiple@bool: yes
          types:
            object:
              attributes:
                label@ref: label
                default:
                  types:
                    string:
                params:
                  types:
                    object:
                      attributes:
                        hidden:
                          types:
                            bool:
                    
    EOD;
	}
	
	function interactionToolbar() : string {
		return <<< EOD
    definitions:
      interaction:
        multiple@bool: yes
        types:
          object:
            attributes:
              after:
                types:
                  list:
              badge:
                types:
                  string:
              class:
                types:
                  string:
              hidden:
                types:
                  bool:
              icon:
                types:
                  string:
              inputs:
                types:
                  list:
              label:
                types:
                  string:
              tooltip:
                types:
                  string:
              uri:
                required@bool: yes
                types:
                  string:
      menu:
        multiple@bool: yes
        types:
          object:
            attributes:
              default:
                types:
                  string:
              hidden:
                types:
                  bool:
              icon:
                types:
                  string:
              items:
                types:
                  object:
                    attributes:
                      interaction:
                        ref: interaction
                      menu:
                        ref: menu
              label:
                types:
                  string:
              tooltip:
                types:
                  string:
    
    schema:
      attributes:
        interaction:
          ref: interaction
        menu:
          ref: menu
    EOD;
	}
	
	function map() : string {
		return <<< EOD
    schema:
      attributes:
        map:
          types:
            object:
              attributes:
                points:
                  types:
                    object:
                      attributes:
                        data:
                          types:
                            object:
                              attributes:
                                point:
                                  multiple@bool: yes
                                  types:
                                    object:
                                      attributes:
                                        latitude:
                                          types:
                                            number:
                                        longitude:
                                          types:
                                            number:
                                        properties:
                                          types:
                                            # [TODO] Object with any attribute
                                            list:
                        fill:
                          types:
                            object:
                              attributes:
                                color_map:
                                  types:
                                    object:
                                      attributes:
                                        property:
                                          types:
                                            string:
                                        colors:
                                          types:
                                            list:
                                default:
                                  types:
                                    string:
                        filter:
                          types:
                            object:
                              attributes:
                                is:
                                  types:
                                    string:
                                    list:
                                not:
                                  types:
                                    string:
                                    list:
                                property:
                                  types:
                                    string:
                        label:
                          types:
                            object:
                              attributes:
                                properties:
                                  types:
                                    list:
                                title:
                                  types:
                                    string:
                        resource:
                          types:
                            object:
                              attributes:
                                uri:
                                  types:
                                    string:
                        size:
                          types:
                            object:
                              attributes:
                                default:
                                  types:
                                    string:
                                value_map:
                                  types:
                                    object:
                                      attributes:
                                        property:
                                          types:
                                            string:
                                        values:
                                          types:
                                            list:
                projection:
                  types:
                    object:
                      attributes:
                        center:
                          types:
                            object:
                              attributes:
                                latitude:
                                  types:
                                    number:
                                longitude:
                                  types:
                                    number:
                        scale:
                          types:
                            number:
                        type:
                          types:
                            # [TODO] mercator, albersUsa, naturalEarth
                            string:
                        zoom:
                          types:
                            object:
                              attributes:
                                latitude:
                                  types:
                                    number:
                                longitude:
                                  types:
                                    number:
                                scale:
                                  types:
                                    number:
                regions:
                  types:
                    object:
                      attributes:
                        fill:
                          types:
                            object:
                              attributes:
                                choropleth:
                                  types:
                                    object:
                                      attributes:
                                        property:
                                          types:
                                            string:
                                        classes:
                                          types:
                                            number:
                                color_key:
                                  types:
                                    object:
                                      attributes:
                                        property:
                                          types:
                                            string:
                                color_map:
                                  types:
                                    object:
                                      attributes:
                                        property:
                                          types:
                                            string:
                                        colors:
                                          types:
                                            list:
                        filter:
                          types:
                            object:
                              attributes:
                                is:
                                  types:
                                    string:
                                    list:
                                not:
                                  types:
                                    string:
                                    list:
                                property:
                                  types:
                                    string:
                        label:
                          types:
                            object:
                              attributes:
                                properties:
                                  types:
                                    list:
                                title:
                                  types:
                                    string:
                        properties:
                          types:
                            object:
                              attributes:
                                join:
                                  required@bool: yes
                                  types:
                                    object:
                                      attributes:
                                        property:
                                          required@bool: yes
                                          types:
                                            string:
                                        # [TODO] upper, lower
                                        case:
                                          types:
                                            string:
                                data:
                                  types:
                                    list:
                                resource:
                                  types:
                                    object:
                                      attributes:
                                        uri:
                                          types:
                                            string:
                resource:
                  types:
                    object:
                      attributes:
                        uri:
                          required@bool: yes
                          types:
                            # [TODO] Format cerb URI
                            string:
    EOD;
	}
	
	function metricDimensions() : string {
		return <<< EOD
    schema:
      attributes:
        extension:
          multiple@bool: yes
          types:
            object:
              attributes:
        number:
          multiple@bool: yes
          types:
            object:
              attributes:
        record:
          multiple@bool: yes
          types:
            object:
              attributes:
                record_type:
                  required@bool: yes
                  types:
                    string:
        text:
          multiple@bool: yes
          types:
            object:
              attributes:
    EOD;
	}

	function metricsExplorerSeries() : string {
		return <<< EOD
    schema:
      attributes:
        series:
          multiple@bool: yes
          types:
            object:
              attributes:
                metric:
                  required@bool: yes
                  types:
                    string:
                function:
                  types:
                    string:
                label:
                  types:
                    string:
                color:
                  types:
                    string:
                type:
                  types:
                    string:
                axis:
                  types:
                    string:
                stack:
                  types:
                    string:
                    number:
                hidden:
                  types:
                    bool:
                    string:
                filters:
                  types:
                    object:
                      attributePatterns:
                        pattern/dimension:
                          match: *
                          attributes:
                            types:
                              string:
    EOD;
	}

	function sheet() : string {
		return <<< EOD
    &columnLabel:
      types:
        string:
    
    schema:
      attributes:
        data:
          types:
            object:
              attributes:
                list:
        
        layout:
          types:
            object:
              attributes:
                colors:
                  types:
                    list:
                filtering:
                  types:
                    bool:
                headings:
                  types:
                    bool:
                paging:
                  types:
                    bool:
                style:
                  types:
                    # [TODO] Possible values: table, etc.
                    string:
                title_column:
                  types:
                    string:
                params:
                  types:
                    list:
        
        columns:
          types:
            object:
              attributes:
                card:
                  multiple@bool: yes
                  types:
                    object:
                      attributes:
                        label@ref: columnLabel
                        params:
                          types:
                            object:
                              attributes:
                                bold:
                                  types:
                                    bool:
                                color:
                                  types:
                                    string:
                                context_key:
                                  types:
                                    string:
                                context_template:
                                  types:
                                    string:
                                context:
                                  types:
                                    string:
                                icon:
                                  types:
                                    string:
                                    object:
                                      attributes:
                                        image_key:
                                          types:
                                            string:
                                        image_template:
                                          types:
                                            string:
                                        image:
                                          types:
                                            string:
                                        record_uri:
                                          types:
                                            string:
                                        svg:
                                          types:
                                            object:
                                              attributes:
                                                data:
                                                  types:
                                                    string:
                                                data_key:
                                                  types:
                                                    string:
                                                data_template:
                                                  types:
                                                    string:
                                id_key:
                                  types:
                                    string:
                                id_template:
                                  types:
                                    string:
                                id:
                                  types:
                                    string:
                                image:
                                  types:
                                    bool:
                                label_key:
                                  types:
                                    string:
                                label_template:
                                  types:
                                    string:
                                label:
                                  types:
                                    string:
                                text_align:
                                  types:
                                    string:
                                text_color:
                                  types:
                                    string:
                                text_size:
                                  types:
                                    string:
                                underline:
                                  types:
                                    bool:
                
                code:
                  multiple@bool: yes
                  types:
                    object:
                      attributes:
                        label@ref: columnLabel
                        params:
                          types:
                            object:
                              attributes:
                                color:
                                  types:
                                    string:
                                syntax:
                                  types:
                                    string:
                                text_color:
                                  types:
                                    string:
                                text_size:
                                  types:
                                    string:
                                value_key:
                                  types:
                                    string:
                                value_template:
                                  types:
                                    string:
                                value:
                                  types:
                                    string:
                
                date:
                  multiple@bool: yes
                  types:
                    object:
                      attributes:
                        label@ref: columnLabel
                        params:
                          types:
                            object:
                              attributes:
                                bold:
                                  types:
                                    bool:
                                color:
                                  types:
                                    string:
                                format:
                                  types:
                                    string:
                                text_align:
                                  types:
                                    string:
                                text_color:
                                  types:
                                    string:
                                text_size:
                                  types:
                                    string:
                                value_key:
                                  types:
                                    string:
                                value_template:
                                  types:
                                    string:
                                value:
                                  types:
                                    string:
                
                icon:
                  multiple@bool: yes
                  types:
                    object:
                      attributes:
                        label@ref: columnLabel
                        params:
                          types:
                            object:
                              attributes:
                                color:
                                  types:
                                    string:
                                image_key:
                                  types:
                                    string:
                                image_template:
                                  types:
                                    string:
                                image:
                                  types:
                                    string:
                                record_uri:
                                  types:
                                    string:
                                svg:
                                  types:
                                    object:
                                      attributes:
                                        data:
                                          types:
                                            string:
                                        data_key:
                                          types:
                                            string:
                                        data_template:
                                          types:
                                            string:
                                text_align:
                                  types:
                                    string:
                                text_color:
                                  types:
                                    string:
                                text_size:
                                  types:
                                    string:
                
                interaction:
                  multiple@bool: yes
                  types:
                    object:
                      attributes:
                        label@ref: columnLabel
                        params:
                          types:
                            object:
                              attributes:
                                bold:
                                  types:
                                    bool:
                                color:
                                  types:
                                    string:
                                icon:
                                  types:
                                    string:
                                    object:
                                      attributes:
                                        image_key:
                                          types:
                                            string:
                                        image_template:
                                          types:
                                            string:
                                        image:
                                          types:
                                            string:
                                        record_uri:
                                          types:
                                            string:
                                        svg:
                                          types:
                                            object:
                                              attributes:
                                                data:
                                                  types:
                                                    string:
                                                data_key:
                                                  types:
                                                    string:
                                                data_template:
                                                  types:
                                                    string:
                                                    
                                inputs:
                                  types:
                                    list:
                                text:
                                  types:
                                    string:
                                text_align:
                                  types:
                                    string:
                                text_color:
                                  types:
                                    string:
                                text_key:
                                  types:
                                    string:
                                text_size:
                                  types:
                                    string:
                                text_template:
                                  types:
                                    string:
                                uri:
                                  types:
                                    string:
                                uri_key:
                                  types:
                                    string:
                                uri_template:
                                  types:
                                    string:
                
                link:
                  multiple@bool: yes
                  types:
                    object:
                      attributes:
                        label@ref: columnLabel
                        params:
                          types:
                            object:
                              attributes:
                                bold:
                                  types:
                                    bool:
                                color:
                                  types:
                                    string:
                                href_key:
                                  types:
                                    string:
                                href_new_tab:
                                  types:
                                    bool:
                                href_template:
                                  types:
                                    string:
                                href:
                                  types:
                                    string:
                                icon:
                                  types:
                                    string:
                                    object:
                                      attributes:
                                        at:
                                          types:
                                            string:
                                        image_key:
                                          types:
                                            string:
                                        image_template:
                                          types:
                                            string:
                                        image:
                                          types:
                                            string:
                                        record_uri:
                                          types:
                                            string:
                                        svg:
                                          types:
                                            object:
                                              attributes:
                                                data:
                                                  types:
                                                    string:
                                                data_key:
                                                  types:
                                                    string:
                                                data_template:
                                                  types:
                                                    string:
                                                    
                                text_key:
                                  types:
                                    string:
                                text_align:
                                  types:
                                    string:
                                text_color:
                                  types:
                                    string:
                                text_size:
                                  types:
                                    string:
                                text_template:
                                  types:
                                    string:
                                text:
                                  types:
                                    string:
                  
                markdown:
                  multiple@bool: yes
                  types:
                    object:
                      attributes:
                        label@ref: columnLabel
                        params:
                          types:
                            object:
                              attributes:
                                color:
                                  types:
                                    string:
                                text_align:
                                  types:
                                    string:
                                text_color:
                                  types:
                                    string:
                                text_size:
                                  types:
                                    string:
                                value_key:
                                  types:
                                    string:
                                value_template:
                                  types:
                                    string:
                                value:
                                  types:
                                    string:
                        
                search_button:
                  multiple@bool: yes
                  types:
                    object:
                      attributes:
                        label@ref: columnLabel
                        params:
                          types:
                            object:
                              attributes:
                                color:
                                  types:
                                    string:
                                context_key:
                                  types:
                                    string:
                                context_template:
                                  types:
                                    string:
                                context:
                                  types:
                                    string:
                                query_key:
                                  types:
                                    string:
                                query_template:
                                  types:
                                    string:
                                query:
                                  types:
                                    string:
                                text_align:
                                  types:
                                    string:
                                text_color:
                                  types:
                                    string:
                                text_size:
                                  types:
                                    string:
                
                search:
                  multiple@bool: yes
                  types:
                    object:
                      attributes:
                        label@ref: columnLabel
                        params:
                          types:
                            object:
                              attributes:
                                bold:
                                  types:
                                    bool:
                                color:
                                  types:
                                    string:
                                context_key:
                                  types:
                                    string:
                                context_template:
                                  types:
                                    string:
                                context:
                                  types:
                                    string:
                                icon:
                                  types:
                                    string:
                                    object:
                                      attributes:
                                        image_key:
                                          types:
                                            string:
                                        image_template:
                                          types:
                                            string:
                                        image:
                                          types:
                                            string:
                                        record_uri:
                                          types:
                                            string:
                                        svg:
                                          types:
                                            object:
                                              attributes:
                                                data:
                                                  types:
                                                    string:
                                                data_key:
                                                  types:
                                                    string:
                                                data_template:
                                                  types:
                                                    string:
                                                    
                                label_key:
                                  types:
                                    string:
                                label_template:
                                  types:
                                    string:
                                label:
                                  types:
                                    string:
                                query_key:
                                  types:
                                    string:
                                query_template:
                                  types:
                                    string:
                                query:
                                  types:
                                    string:
                                text_align:
                                  types:
                                    string:
                                text_color:
                                  types:
                                    string:
                                text_size:
                                  types:
                                    string:
                                underline:
                                  types:
                                    bool:
                                    
                
                selection:
                  multiple@bool: yes
                  types:
                    object:
                      attributes:
                        params:
                          types:
                            object:
                              attributes:
                                color:
                                  types:
                                    string:
                                mode:
                                  types:
                                    string:
                                selectable:
                                  types:
                                    string:
                                text_align:
                                  types:
                                    string:
                                text_color:
                                  types:
                                    string:
                                text_size:
                                  types:
                                    string:
                                value_key:
                                  types:
                                    string:
                                value_template:
                                  types:
                                    string:
                                value:
                                  types:
                                    string:
                
                slider:
                  multiple@bool: yes
                  types:
                    object:
                      attributes:
                        label@ref: columnLabel
                        params:
                          types:
                            object:
                              attributes:
                                max:
                                  types:
                                    number:
                                min:
                                  types:
                                    number:
                                show_labels:
                                  types:
                                    bool:
                                text_align:
                                  types:
                                    string:
                                text_size:
                                  types:
                                    string:
                                threshold_colors:
                                  types:
                                    list:
                                value_key:
                                  types:
                                    string:
                                value_template:
                                  types:
                                    string:
                                value:
                                  types:
                                    string:
                
                text:
                  multiple@bool: yes
                  types:
                    object:
                      attributes:
                        label@ref: columnLabel
                        params:
                          types:
                            object:
                              attributes:
                                bold:
                                  types:
                                    bool:
                                color:
                                  types:
                                    string:
                                icon:
                                  types:
                                    string:
                                    object:
                                      attributes:
                                        image_key:
                                          types:
                                            string:
                                        image_template:
                                          types:
                                            string:
                                        image:
                                          types:
                                            string:
                                        record_uri:
                                          types:
                                            string:
                                        svg:
                                          types:
                                            object:
                                              attributes:
                                                data:
                                                  types:
                                                    string:
                                                data_key:
                                                  types:
                                                    string:
                                                data_template:
                                                  types:
                                                    string:
                                                    
                                text_align:
                                  types:
                                    string:
                                text_color:
                                  types:
                                    string:
                                text_size:
                                  types:
                                    string:
                                value_key:
                                  types:
                                    string:
                                value_map:
                                  types:
                                    # [TODO]
                                    list:
                                value_template:
                                  types:
                                    string:
                                value:
                                  types:
                                    string:
                
                time_elapsed:
                  multiple@bool: yes
                  types:
                    object:
                      attributes:
                        label@ref: columnLabel
                        params:
                          types:
                            object:
                              attributes:
                                bold:
                                  types:
                                    bool:
                                color:
                                  types:
                                    string:
                                precision:
                                  types:
                                    number:
                                text_align:
                                  types:
                                    string:
                                text_color:
                                  types:
                                    string:
                                text_size:
                                  types:
                                    string:
                                value_key:
                                  types:
                                    string:
                                value_template:
                                  types:
                                    string:
                                value:
                                  types:
                                    string:
                
                toolbar:
                  multiple@bool: yes
                  types:
                    object:
                      attributes:
                        label@ref: columnLabel
                        params:
                          types:
                            object:
                              attributes:
                                kata:
                                  types:
                                    list:
                                text_align:
                                  types:
                                    string:
                                text_size:
                                  types:
                                    string:
    EOD;
	}
	
	function snippetPrompts() : string {
		return <<< EOD
    schema:
      nameFormat: variable
      attributes:
        checkbox:
          multiple@bool: yes
          types:
            object:
              attributes:
                label:
                  required@bool: yes
                  types:
                    string:
                default:
                  types:
                    bit:
                    bool:
                required:
                  types:
                    bool:
        chooser:
          multiple@bool: yes
          types:
            object:
              attributes:
                label:
                  required@bool: yes
                  types:
                    string:
                default:
                  types:
                    string:
                params:
                  types:
                    object:
                      attributes:
                        type:
                          types:
                            # [TODO] Record type (format)
                            string:
                        query:
                          types:
                            string:
                required:
                  types:
                    bool:
        picklist:
          multiple@bool: yes
          types:
            object:
              attributes:
                label:
                  required@bool: yes
                  types:
                    string:
                default:
                  types:
                    string:
                params:
                  types:
                    object:
                      attributes:
                        options:
                          types:
                            # [TODO] Each list item must be a string
                            list:
                required:
                  types:
                    bool:
        text:
          multiple@bool: yes
          types:
            object:
              attributes:
                label:
                  required@bool: yes
                  types:
                    string:
                default:
                  types:
                    string:
                params:
                  types:
                    object:
                      attributes:
                        multiple:
                          types:
                            bit:
                            bool:
                required:
                  types:
                    bool:
    EOD;
	}
	
	function workflow() : string {
		return <<< EOD
    schema:
      attributes:
        extensions:
          multiple@bool: no
          types:
            object:
              attributes:
                activity:
                  multiple@bool: yes
                  types:
                    object:
                      attributes:
                        id:
                          required@bool: yes
                          multiple@bool: no
                          types:
                            string:
                        label:
                          required@bool: yes
                          multiple@bool: no
                          types:
                            string:
                        message:
                          multiple@bool: no
                          types:
                            string:
                permission:
                  multiple@bool: yes
                  types:
                    object:
                      attributes:
                        id:
                          required@bool: yes
                          multiple@bool: no
                          types:
                            string:
                        label:
                          required@bool: yes
                          multiple@bool: no
                          types:
                            string:
                translation:
                  multiple@bool: yes
                  types:
                    object:
                      attributes:
                        id:
                          required@bool: yes
                          multiple@bool: no
                          types:
                            string:
                        langs:
                          required@bool: yes
                          multiple@bool: no
                          types:
                            object:
                              attributePatterns:
                                pattern/lang:
                                  match: *_*
                                  attributes:
                                    types:
                                      string:
        records:
          multiple@bool: no
          types:
            object:
              attributePatterns:
                pattern/record_type:
                  match: *
                  attributes:
                    multiple@bool: yes
                    types:
                      object:
                        attributes:
                          deletionPolicy:
                            types:
                              string:
                          updatePolicy:
                            types:
                              string:
                          fields:
                            types:
                              list:
        workflow:
          multiple@bool: no
          types:
            object:
              attributes:
                config:
                  multiple@bool: no
                  types:
                    object:
                      attributes:
                        chooser:
                          multiple@bool: yes
                          types:
                            object:
                              attributes:
                                default:
                                  multiple@bool: no
                                  types:
                                    list:
                                    string:
                                label:
                                  multiple@bool: no
                                  types:
                                    string:
                                multiple:
                                  multiple@bool: no
                                  types:
                                    string:
                                record_query:
                                  multiple@bool: no
                                  types:
                                    string:
                                record_type:
                                  required@bool: yes
                                  multiple@bool: no
                                  types:
                                    string:
                        query:
                          multiple@bool: yes
                          types:
                            object:
                              attributes:
                                default:
                                  multiple@bool: no
                                  types:
                                    string:
                                label:
                                  multiple@bool: no
                                  types:
                                    string:
                                record_type:
                                  required@bool: yes
                                  multiple@bool: no
                                  types:
                                    string:
                        picklist:
                          multiple@bool: yes
                          types:
                            object:
                              attributes:
                                default:
                                  multiple@bool: no
                                  types:
                                    list:
                                    string:
                                label:
                                  multiple@bool: no
                                  types:
                                    string:
                                multiple:
                                  multiple@bool: no
                                  types:
                                    bit:
                                    bool:
                                options:
                                  multiple@bool: no
                                  types:
                                    list:
                        text:
                          multiple@bool: yes
                          types:
                            object:
                              attributes:
                                default:
                                  multiple@bool: no
                                  types:
                                    string:
                                label:
                                  multiple@bool: no
                                  types:
                                    string:
                                multiple:
                                  multiple@bool: no
                                  types:
                                    bit:
                                    bool:
                instructions:
                  multiple@bool: no
                  types:
                    string:
                name:
                  multiple@bool: no
                  types:
                    string:
                description:
                  multiple@bool: no
                  types:
                    string:
                requirements:
                  multiple@bool: no
                  types:
                    object:
                      attributes:
                        cerb_version:
                          multiple@bool: no
                          types:
                            string:
                        cerb_plugins:
                          multiple@bool: no
                          types:
                            string:
                version:
                  multiple@bool: no
                  types:
                    number:
                website:
                  multiple@bool: no
                  types:
                    string:
    EOD;
	}
	
	function worklistExport() : string {
		return <<< EOD
    schema:
      nameFormat: variable
      attributes:
        column:
          required@bool: yes
          multiple@bool: yes
          types:
            object:
              attributes:
                label:
                  types:
                    string:
                value:
                  types:
                    list:
                    string:
    EOD;		
	}
}

class _CerbApplication_Packages {
	function prompts($json_string) {
		$json = Cerb_Packages::loadPackageFromJson($json_string);
		return Cerb_Packages::getPromptsFromjson($json);
	}
	
	/**
	 * @param string $json_string
	 * @param array $prompts
	 * @param array $records_created
	 * @param array $records_modified
	 * @return bool|null
	 * @throws Exception_DevblocksValidationError
	 */
	function import($json_string, array $prompts=[], array &$records_created=[], array &$records_modified=[]) : ?bool {
		$json = Cerb_Packages::loadPackageFromJson($json_string);
		return Cerb_Packages::importFromJson($json, $prompts, $records_created, $records_modified);
	}
	
	function importToLibraryFromString($package_json) {
		$db = DevblocksPlatform::services()->database();
		
		if(false === (@$package_data = json_decode($package_json, true)))
			return;
		
		if(!($library_meta = ($package_data['package']['library'] ?? null)))
			return;
		
		if(!($package_uri = $library_meta['uri'] ?? ''))
			return;
		
		if(!($package_id = $db->GetOneMaster(sprintf("SELECT id FROM package_library WHERE uri = %s", $db->qstr($library_meta['uri']))))) {
			$db->ExecuteMaster(sprintf("INSERT INTO package_library (uri, name, description, instructions, point, updated_at, package_json) ".
				"VALUES (%s, %s, %s, %s, %s, %d, %s)",
				$db->qstr($package_uri),
				$db->qstr($library_meta['name'] ?? ''),
				$db->qstr($library_meta['description'] ?? ''),
				$db->qstr($library_meta['instructions'] ?? ''),
				$db->qstr($library_meta['point'] ?? ''),
				time(),
				$db->qstr($package_json)
			));
			$package_id = $db->LastInsertId();
		
		} else {
			$db->ExecuteMaster(sprintf("UPDATE package_library SET name=%s, description=%s, instructions=%s, point=%s, updated_at=%d, package_json=%s WHERE uri = %s",
				$db->qstr($library_meta['name'] ?? ''),
				$db->qstr($library_meta['description'] ?? ''),
				$db->qstr($library_meta['instructions'] ?? ''),
				$db->qstr($library_meta['point'] ?? ''),
				time(),
				$db->qstr($package_json),
				$db->qstr($package_uri)
			));
		}
		
		// Package art
		//
		// `image` is polymorphic and single-valued: an embedded `data:` image (PNG or SVG) is stored as
		// an avatar blob, any other non-empty value is an icon spec kept on the package's `icon`
		// column, and empty means "use the per-type default". Reconcile on every import so exactly one
		// of {avatar blob, icon spec} survives and the other is cleared -- otherwise a package that
		// switched from an image to an icon would keep its stale blob (has_image stays true).
		if($package_id && array_key_exists('image', $library_meta))
			$this->setLibraryArt($package_id, $library_meta['image'] ?? '');
	}

	/**
	 * Reconcile a package's placeholder art from a `library.image` value: an embedded `data:` image
	 * (PNG or SVG) becomes an avatar blob, anything else is stored verbatim as the `icon` spec --
	 * "<cerb-icon> [<background> [<foreground>]]", e.g. "todo" or "todo #7f7f7f #ffffff". The two are
	 * mutually exclusive; whichever the package now uses clears the other.
	 */
	function setLibraryArt($package_id, $imagedata) : void {
		$db = DevblocksPlatform::services()->database();

		$storage = new DevblocksStorageEngineDisk();
		$storage->setOptions([]);

		$imagedata = strval($imagedata);
		$content_type = null;

		if(DevblocksPlatform::strStartsWith($imagedata,'data:image/png;base64,')) {
			$content_type = 'image/png';
			$imagedata = base64_decode(substr($imagedata, strlen('data:image/png;base64,')));
		} else if(DevblocksPlatform::strStartsWith($imagedata,'data:image/svg+xml;base64,')) {
			$content_type = 'image/svg+xml';
			$imagedata = base64_decode(substr($imagedata, strlen('data:image/svg+xml;base64,')));
		}

		if($content_type && false !== $imagedata) {
			// Embedded image → store the blob and clear any icon-name override (image supersedes it)
			if(!($storage_id = $db->GetOneMaster(sprintf("SELECT id FROM context_avatar WHERE context = %s AND context_id = %d", $db->qstr('cerberusweb.contexts.package.library'), $package_id)))) {
				$sql = sprintf("INSERT INTO context_avatar (context,context_id,content_type,is_approved,updated_at) ".
					"VALUES (%s,%d,%s,%d,%d)",
					$db->qstr('cerberusweb.contexts.package.library'),
					$package_id,
					$db->qstr($content_type),
					1,
					time()
				);
				$db->ExecuteMaster($sql);

				$storage_id = $db->LastInsertId();
			} else {
				$sql = sprintf("UPDATE context_avatar SET content_type=%s, is_approved=%d, updated_at=%d WHERE context = %s AND context_id = %d",
					$db->qstr($content_type),
					1,
					time(),
					$db->qstr('cerberusweb.contexts.package.library'),
					$package_id
				);
				$db->ExecuteMaster($sql);
			}

			// Put in storage
			$storage_key = $storage->put('context_avatar', $storage_id, $imagedata);

			// Update record key
			$sql = sprintf("UPDATE context_avatar SET storage_extension = %s, storage_key = %s, storage_size = %d WHERE id = %d",
				$db->qstr('devblocks.storage.engine.disk'),
				$db->qstr($storage_key),
				strlen($imagedata),
				$storage_id
			);
			$db->ExecuteMaster($sql);

			$db->ExecuteMaster(sprintf("UPDATE package_library SET icon = '' WHERE id = %d", $package_id));

		} else {
			// Not an embedded image: it's an icon spec (or empty, or an unrecognized `data:` type).
			// Store it and remove any previously-stored avatar blob so the client renders the icon /
			// per-type default instead of a stale image. Model_PackageLibrary parses the spec -- an
			// unknown icon name or a non-hex color degrades to that part's default rather than failing.
			// Trailing whitespace would survive a round-trip through the column, so normalize it here.
			$icon = DevblocksPlatform::strStartsWith($imagedata,'data:') ? '' : trim($imagedata);

			$db->ExecuteMaster(sprintf("UPDATE package_library SET icon = %s WHERE id = %d",
				$db->qstr($icon),
				$package_id
			));

			DAO_ContextAvatar::deleteByContext(CerberusContexts::CONTEXT_PACKAGE, $package_id);
		}
	}
	
	// Sync the bundled library from disk, re-importing only the packages whose file contents changed.
	// SHA2() on the stored `package_json` matches PHP hash(), so the comparison needs no extra column.
	function importToLibraryFromPath($package_basepath=null) {
		$db = DevblocksPlatform::services()->database();

		if(is_null($package_basepath))
			$package_basepath = APP_PATH . '/features/cerberusweb.core/packages/library/';

		if(false === ($package_realpath = realpath($package_basepath)))
			return;

		$hashes = array_column(
			$db->GetArrayMaster("SELECT uri, SHA2(package_json, 256) AS hash FROM package_library"),
			'hash',
			'uri'
		);

		$dir = new RecursiveDirectoryIterator($package_realpath);
		$iter = new RecursiveIteratorIterator($dir);
		$regex = new RegexIterator($iter, '/^.+\.json/i', RecursiveRegexIterator::GET_MATCH);

		foreach($regex as $package_file => $o) {
			if(false == ($package_json = file_get_contents($package_file)))
				continue;

			if(!($package_uri = @json_decode($package_json, true)['package']['library']['uri'] ?? ''))
				continue;

			if(($hashes[$package_uri] ?? null) === hash('sha256', $package_json))
				continue;

			$this->importToLibraryFromString($package_json);
		}
	}
};
