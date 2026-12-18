<?php
@ini_set('yaml.decode_php', 'off');
@putenv('GDFONTPATH=' . realpath(APP_TEMP_PATH));

if(!defined('APP_DB_PCONNECT'))
	define('APP_DB_PCONNECT',false);

if(!defined('APP_DB_ENGINE'))
	define('APP_DB_ENGINE','InnoDB');

if(!defined('APP_DB_DATABASE'))
	define('APP_DB_DATABASE','');

if(!defined('APP_DB_HOST'))
	define('APP_DB_HOST','');

if(!defined('APP_DB_PORT'))
	define('APP_DB_PORT', '');

if(!defined('APP_DB_USER'))
	define('APP_DB_USER','');

if(!defined('APP_DB_PASS'))
	define('APP_DB_PASS','');

if(!defined('APP_DB_READER_HOST'))
	define('APP_DB_READER_HOST', defined('APP_DB_SLAVE_HOST') ? APP_DB_SLAVE_HOST : '');

if(!defined('APP_DB_READER_PORT'))
	define('APP_DB_READER_PORT', '');

if(!defined('APP_DB_READER_USER'))
	define('APP_DB_READER_USER', defined('APP_DB_SLAVE_USER') ? APP_DB_SLAVE_USER : '');

if(!defined('APP_DB_READER_PASS'))
	define('APP_DB_READER_PASS', defined('APP_DB_SLAVE_PASS') ? APP_DB_SLAVE_PASS : '');

if(!defined('APP_DB_OPT_MASTER_CONNECT_TIMEOUT_SECS'))
	define('APP_DB_OPT_MASTER_CONNECT_TIMEOUT_SECS', 3);

if(!defined('APP_DB_OPT_MASTER_READ_TIMEOUT_SECS'))
	define('APP_DB_OPT_MASTER_READ_TIMEOUT_SECS', 30);

if(!defined('APP_DB_OPT_READER_CONNECT_TIMEOUT_SECS'))
	define('APP_DB_OPT_READER_CONNECT_TIMEOUT_SECS', 3);

if(!defined('APP_DB_OPT_READER_READ_TIMEOUT_SECS'))
	define('APP_DB_OPT_READER_READ_TIMEOUT_SECS', 30);

if(!defined('APP_DB_OPT_READ_MASTER_AFTER_WRITE'))
	define('APP_DB_OPT_READ_MASTER_AFTER_WRITE', 0);

if(!defined('APP_DB_OPT_CONNECTION_RECONNECTS'))
	define('APP_DB_OPT_CONNECTION_RECONNECTS', 5);

if(!defined('APP_DB_OPT_CONNECTION_RECONNECTS_WAIT_MS'))
	define('APP_DB_OPT_CONNECTION_RECONNECTS_WAIT_MS', 2000);

if(!defined('APP_HOSTNAME'))
	define('APP_HOSTNAME', '');
	
if(!defined('DEVBLOCKS_LANGUAGE'))
	define('DEVBLOCKS_LANGUAGE','en');

if(!defined('DEVBLOCKS_REWRITE'))
	define('DEVBLOCKS_REWRITE',false);

if(!defined('DEVBLOCKS_CACHE_ENGINE'))
	define('DEVBLOCKS_CACHE_ENGINE', 'devblocks.cache.engine.disk');

if(!defined('DEVBLOCKS_CACHE_ENGINE_PREVENT_CHANGE'))
	define('DEVBLOCKS_CACHE_ENGINE_PREVENT_CHANGE', false);
	
if(!defined('DEVBLOCKS_CACHE_ENGINE_OPTIONS'))
	define('DEVBLOCKS_CACHE_ENGINE_OPTIONS', json_encode(array()));

if(!defined('DEVBLOCKS_HTTP_PROXY'))
	define('DEVBLOCKS_HTTP_PROXY', '');

if(!defined('DEVBLOCKS_SEARCH_ENGINE_PREVENT_CHANGE'))
	define('DEVBLOCKS_SEARCH_ENGINE_PREVENT_CHANGE', false);

// CIDRs to refuse as outbound HTTP destinations (see DevblocksHttpEgressFilter). The
// default is the cloud instance metadata services, which hand out credentials to anything
// able to make this server issue a request. Private ranges stay reachable because pointing
// an LLM endpoint, webhook, or automation at an internal service is a supported
// configuration.
//
// Link-local is blocked wholesale rather than enumerating 169.254.169.254 (AWS EC2 IMDS,
// and what GCP, Azure, OCI, DigitalOcean and Hetzner all answer on), 169.254.170.2 (ECS
// task role credentials) and 169.254.170.23 (ECS/EKS Pod Identity). Azure's WireServer and
// Alibaba's metadata service sit in PUBLIC address space, so a private-range filter would
// miss them.
//
// Defining this in the config file REPLACES the default, so a hardened install that adds
// its own (e.g. '10.0.0.0/8') should keep these entries too. In the config file rather
// than a setting on purpose -- changing egress should take filesystem access, not an
// admin session.
if(!defined('DEVBLOCKS_HTTP_BLOCK_CIDRS'))
	define('DEVBLOCKS_HTTP_BLOCK_CIDRS', [
		'169.254.0.0/16',     // Link-local: AWS EC2 IMDS, ECS task creds, Pod Identity, GCP, Azure, OCI, DO, Hetzner
		'fd00:ec2::/64',      // AWS IMDS over IPv6 (::254) and Pod Identity (::23)
		'168.63.129.16/32',   // Azure WireServer -- public address space
		'100.100.100.200/32', // Alibaba Cloud metadata -- public address space
	]);

if(!defined('DEVBLOCKS_STORAGE_ENGINE_PREVENT_CHANGE'))
	define('DEVBLOCKS_STORAGE_ENGINE_PREVENT_CHANGE', false);

if(!defined('APP_DEFAULT_CONTROLLER'))
	define('APP_DEFAULT_CONTROLLER',''); // 404?

if(!defined('APP_PATH'))
	define('APP_PATH',realpath(dirname(__FILE__) . '/../../'));

if(!defined('APP_STORAGE_PATH'))
	define('APP_STORAGE_PATH',APP_PATH . '/storage');

if(!defined('APP_TEMP_PATH'))
	define('APP_TEMP_PATH',APP_STORAGE_PATH . '/tmp');

if(!defined('APP_SMARTY_COMPILE_PATH'))
	define('APP_SMARTY_COMPILE_PATH',APP_TEMP_PATH . '/templates_c');

if(!defined('APP_SMARTY_SANDBOX_COMPILE_PATH'))
	define('APP_SMARTY_SANDBOX_COMPILE_PATH',APP_TEMP_PATH . '/templates_c');

if(!defined('APP_SMARTY_COMPILE_USE_SUBDIRS'))
	define('APP_SMARTY_COMPILE_USE_SUBDIRS', false);

if(!defined('APP_SMARTY_COMPILE_PATH_MULTI_TENANT'))
	define('APP_SMARTY_COMPILE_PATH_MULTI_TENANT', false);

if(!defined('APP_SMARTY_SANDBOX_COMPILE_PATH_MULTI_TENANT'))
	define('APP_SMARTY_SANDBOX_COMPILE_PATH_MULTI_TENANT', false);

if(!defined('DEVBLOCKS_PATH'))
	define('DEVBLOCKS_PATH',APP_PATH . '/libs/devblocks/');

if(!defined('LANG_CHARSET_CODE'))
	define('LANG_CHARSET_CODE','utf-8');

if(!defined('DB_CHARSET_CODE'))
	define('DB_CHARSET_CODE','utf8');

if(!defined('APP_SESSION_NAME'))
	define('APP_SESSION_NAME', 'Devblocks');

if(!defined('AUTHORIZED_IPS_DEFAULTS'))
	define('AUTHORIZED_IPS_DEFAULTS', '');

if(!defined('APP_SECURITY_CSP_DEFAULT_SRC'))
	define('APP_SECURITY_CSP_DEFAULT_SRC', defined('APP_SECURITY_CSP_DEFAULT_SRC') ? APP_SECURITY_CSP_DEFAULT_SRC : '');

if(!defined('APP_SECURITY_CSP_FRAME_SRC'))
	define('APP_SECURITY_CSP_FRAME_SRC', defined('APP_SECURITY_CSP_FRAME_SRC') ? APP_SECURITY_CSP_FRAME_SRC : '');

if(!defined('APP_SECURITY_CSP_IMG_SRC'))
	define('APP_SECURITY_CSP_IMG_SRC', defined('APP_SECURITY_CSP_IMG_SRC') ? APP_SECURITY_CSP_IMG_SRC : '');

if(!defined('APP_SECURITY_CSP_MEDIA_SRC'))
	define('APP_SECURITY_CSP_MEDIA_SRC', defined('APP_SECURITY_CSP_MEDIA_SRC') ? APP_SECURITY_CSP_MEDIA_SRC : '');

if(!defined('APP_SECURITY_CSP_OBJECT_SRC'))
	define('APP_SECURITY_CSP_OBJECT_SRC', defined('APP_SECURITY_CSP_OBJECT_SRC') ? APP_SECURITY_CSP_OBJECT_SRC : '');

if(!defined('APP_SECURITY_CSP_SCRIPT_SRC'))
	define('APP_SECURITY_CSP_SCRIPT_SRC', defined('APP_SECURITY_CSP_SCRIPT_SRC') ? APP_SECURITY_CSP_SCRIPT_SRC : '');

if(!defined('APP_SECURITY_CSP_STYLE_SRC'))
	define('APP_SECURITY_CSP_STYLE_SRC', defined('APP_SECURITY_CSP_STYLE_SRC') ? APP_SECURITY_CSP_STYLE_SRC : '');

if(!defined('APP_SECURITY_FIREWALL_ALLOWLIST'))
	define('APP_SECURITY_FIREWALL_ALLOWLIST', defined('APP_SECURITY_FIREWALL_WHITELIST') ? APP_SECURITY_FIREWALL_WHITELIST : '');

if(!defined('APP_SECURITY_FRAMEOPTIONS'))
	define('APP_SECURITY_FRAMEOPTIONS','self'); // none, self

if(!defined('DEVELOPMENT_ARCHIVE_PARSER_MSGSOURCE'))
	define('DEVELOPMENT_ARCHIVE_PARSER_MSGSOURCE', false);

if(!defined('DEVELOPMENT_MODE'))
	define('DEVELOPMENT_MODE', false);

if(!defined('DEVELOPMENT_MODE_QUERIES'))
	define('DEVELOPMENT_MODE_QUERIES', false);

if(!defined('DEVELOPMENT_MODE_ALLOW_CSRF'))
	define('DEVELOPMENT_MODE_ALLOW_CSRF', false);

if(!defined('DEVELOPMENT_MODE_ALLOW_DEBUG'))
	define('DEVELOPMENT_MODE_ALLOW_DEBUG', false);

if(!defined('DEVELOPMENT_MODE_SECURITY_SCAN'))
	define('DEVELOPMENT_MODE_SECURITY_SCAN', false);

if(!defined('APP_OPT_DEPRECATED_PORTAL_CUSTOM_TEMPLATES'))
	define('APP_OPT_DEPRECATED_PORTAL_CUSTOM_TEMPLATES', true);

if(!defined('APP_OPT_DEPRECATED_PROFILE_QUICK_SEARCH'))
	define('APP_OPT_DEPRECATED_PROFILE_QUICK_SEARCH', false);

if(!defined('APP_OPT_FULLTEXT_OPTIMIZE_IN_EXISTS'))
	define('APP_OPT_FULLTEXT_OPTIMIZE_IN_EXISTS', true);

if(!defined('APP_OPT_FULLTEXT_ALLOW_WILDCARDS'))
	define('APP_OPT_FULLTEXT_ALLOW_WILDCARDS', false);

if(!defined('APP_OPT_FULLTEXT_THRESHOLD_IDS'))
	define('APP_OPT_FULLTEXT_THRESHOLD_IDS', 1000);

if(!defined('APP_OPT_FULLTEXT_THRESHOLD_EXISTS'))
	define('APP_OPT_FULLTEXT_THRESHOLD_EXISTS', 10000);

if(!defined('APP_OPT_PARSER_ATTACHMENT_DUPE_WITH_FILENAME'))
	define('APP_OPT_PARSER_ATTACHMENT_DUPE_WITH_FILENAME', false);

if(!defined('APP_OPT_SQL_SUBQUERY_TO_IDS'))
	define('APP_OPT_SQL_SUBQUERY_TO_IDS', false);

if(!defined('APP_OPT_SQL_SUBQUERY_TO_IDS_LIMIT'))
	define('APP_OPT_SQL_SUBQUERY_TO_IDS_LIMIT', 500);

if(!defined('APP_OPT_GROUP_BEHAVIOR_TRIGGERS'))
	define('APP_OPT_GROUP_BEHAVIOR_TRIGGERS', false);

if(!defined('APP_OPT_IIS_LEGACY_REWRITE'))
	define('APP_OPT_IIS_LEGACY_REWRITE', false);

if(!defined('APP_OPT_AUTOCOMPLETE_TICKET_QUERY'))
	define('APP_OPT_AUTOCOMPLETE_TICKET_QUERY', '');

// ----

@date_default_timezone_set(date_default_timezone_get());
@ignore_user_abort(true);