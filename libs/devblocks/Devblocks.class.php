<?php

use League\CommonMark\Environment\Environment;
use League\CommonMark\Extension\Attributes\AttributesExtension;
use League\CommonMark\Extension\CommonMark\CommonMarkCoreExtension;
use League\CommonMark\Extension\ExternalLink\ExternalLinkExtension;
use League\CommonMark\Extension\GithubFlavoredMarkdownExtension;
use League\CommonMark\MarkdownConverter;
use TijsVerkoyen\CssToInlineStyles\CssToInlineStyles;

include_once(DEVBLOCKS_PATH . "api/Engine.php");

include_once(DEVBLOCKS_PATH . "api/services/bootstrap/logging.php");
include_once(DEVBLOCKS_PATH . "api/services/bootstrap/cache.php");
include_once(DEVBLOCKS_PATH . "api/services/bootstrap/database.php");
include_once(DEVBLOCKS_PATH . "api/services/bootstrap/classloader.php");

const PLATFORM_BUILD = 2026080701;

class _DevblocksServices {
	private static $_instance = null;
	
	private function __construct() {}
	
	static function getInstance() {
		if(is_null(self::$_instance))
			self::$_instance = new _DevblocksServices();
		
		return self::$_instance;
	}
	
	/**
	 * 
	 * @return _DevblocksAutomationService
	 */
	function automation() {
		return _DevblocksAutomationService::getInstance();
	}

	/**
	 *
	 * @return _DevblocksAwsService
	 */
	function aws() {
		return _DevblocksAwsService::getInstance();
	}

	/**
	 *
	 * @return _DevblocksBayesClassifierService
	 */
	function bayesClassifier() {
		return _DevblocksBayesClassifierService::getInstance();
	}
	
	/**
	 * 
	 * @return _DevblocksCacheManager
	 */
	function cache() {
		return _DevblocksCacheManager::getInstance();
	}
	
	/**
	 * 
	 * @return _DevblocksCaptchaService
	 */
	function captcha() {
		return _DevblocksCaptchaService::getInstance();
	}
	
	/**
	 *
	 * @return _DevblocksChartService
	 */
	function chart() {
		return _DevblocksChartService::getInstance();
	}
	
	/**
	 * 
	 * @return _DevblocksClassLoadManager
	 */
	function classloader() {
		return _DevblocksClassLoadManager::getInstance();
	}
	
	/**
	 * 
	 * @return _DevblocksDataService
	 */
	function data() {
		return _DevblocksDataService::getInstance();
	}
	
	/**
	 * 
	 * @return _DevblocksDatabaseManager|NULL
	 */
	function database() {
		return _DevblocksDatabaseManager::getInstance();
	}
	
	function dataset() : _DevblocksDatasetService {
		return _DevblocksDatasetService::getInstance();
	}
	
	/**
	 * 
	 * @return _DevblocksDateManager
	 */
	function date() {
		return _DevblocksDateManager::getInstance();
	}
	
	/**
	 * 
	 * @return _DevblocksEncryptionService
	 */
	function encryption() {
		return _DevblocksEncryptionService::getInstance();
	}
	
	/**
	 * 
	 * @return _DevblocksEventManager
	 */
	function event() {
		return _DevblocksEventManager::getInstance();
	}
	
	/**
	 *
	 * @return _DevblocksFileService
	 */
	function file() {
		return _DevblocksFileService::getInstance();
	}
	
	/**
	 * 
	 * @return _DevblocksHttpService
	 */
	function http() {
		return _DevblocksHttpService::getInstance();
	}
	
	/**
	 * 
	 * @return Extension_DevblocksGpgEngine
	 */
	function gpg() {
		return _DevblocksGPGService::getInstance();
	}
	
	/**
	 *
	 * @return _DevblocksKataService
	 */
	function kata() {
		return _DevblocksKataService::getInstance();
	}

	function llm() : _DevblocksLlmService {
		return _DevblocksLlmService::getInstance();
	}
	
	/**
	 * 
	 * @param string $prefix
	 * @return _DevblocksLogManager
	 */
	function log($prefix=null) {
		return _DevblocksLogManager::getConsoleLog($prefix);
	}
	
	/**
	 * 
	 * @return _DevblocksEmailManager
	 */
	function mail() {
		return _DevblocksEmailManager::getInstance();
	}
	
	/**
	 * @return _DevblocksMetricsService
	 */
	function metrics() {
		return _DevblocksMetricsService::getInstance();
	}
	
	/**
	 * @return _DevblocksMultiFactorAuthService
	 */
	function mfa() {
		return _DevblocksMultiFactorAuthService::getInstance();
	}
	
	/**
	 * @return _DevblocksOAuthService
	 */
	function oauth() {
		return _DevblocksOAuthService::getInstance();
	}
	
	/**
	 * 
	 * @return _DevblocksNaturalLanguageManager
	 */
	function nlp() {
		return _DevblocksNaturalLanguageManager::getInstance();
	}
	
	/**
	 * 
	 * @param integer $inputs
	 * @param integer $hiddens
	 * @param integer $outputs
	 * @param float $learning_rate
	 * @return DevblocksNeuralNetwork
	 */
	function neuralNetwork($inputs, $hiddens, $outputs, $learning_rate) {
		return _DevblocksNeuralNetworkService::createNeuralNetwork($inputs, $hiddens, $outputs, $learning_rate);
	}
	
	/**
	 * 
	 * @return _DevblocksPluginSettingsManager
	 */
	function pluginSettings() {
		return _DevblocksPluginSettingsManager::getInstance();
	}
	
	/**
	 * @return _DevblocksQueueService
	 */
	function queue() {
		return _DevblocksQueueService::getInstance();
	}
	
	/**
	 * @return _DevblocksRecordsService
	 */
	function records() {
		return _DevblocksRecordsService::getInstance();
	}
	
	/**
	 * 
	 * @return _DevblocksRegistryManager
	 */
	function registry() {
		return _DevblocksRegistryManager::getInstance();
	}
	
	/**
	 *
	 * @return _DevblocksSearchService
	 */
	function search() : _DevblocksSearchService {
		return _DevblocksSearchService::getInstance();
	}
	
	/**
	 * 
	 * @return _DevblocksSessionManager
	 */
	function session() {
		return _DevblocksSessionManager::getInstance();
	}
	
	/**
	 * 
	 * @return _DevblocksSheetService
	 */
	function sheet() {
		return _DevblocksSheetService::getInstance();
	}
	
	/**
	 *
	 * @return _DevblocksStatsService
	 */
	function stats() {
		return _DevblocksStatsService::getInstance();
	}
	
	/**
	 * 
	 * @return _DevblocksStringService
	 */
	function string() {
		return _DevblocksStringService::getInstance();
	}
	
	/**
	 * 
	 * @return Smarty
	 */
	function template() {
		return _DevblocksTemplateManager::getInstance();
	}
	
	/**
	 * 
	 * @return _DevblocksTemplateBuilder
	 */
	function templateBuilder() {
		return _DevblocksTemplateBuilder::getInstance();
	}
	
	/**
	 * 
	 * @return Smarty
	 */
	function templateSandbox() {
		return _DevblocksTemplateManager::getInstanceSandbox();
	}
	
	/**
	 * @return _DevblocksUiManager
	 */
	function ui() {
		return _DevblocksUiManager::getInstance();
	}
	
	/**
	 * 
	 * @return _DevblocksUrlManager
	 */
	function url() {
		return _DevblocksUrlManager::getInstance();
	}
	
	/**
	 * 
	 * @return _DevblocksValidationService
	 */
	function validation() {
		return new _DevblocksValidationService();
	}
	
	function vobject() : _DevblocksVObjectService {
		return _DevblocksVObjectService::getInstance();
	}
	
	public function workflow() : _DevblocksWorkflowService{
		return _DevblocksWorkflowService::getInstance();
	}
}

/**
 * A platform container for plugin/extension registries.
 *
 * @author Jeff Standen <jeff@webgroupmedia.com>
 */
class DevblocksPlatform extends DevblocksEngine {
	const TRANSLATE_NONE = 0;
	const TRANSLATE_UCFIRST = 1;
	const TRANSLATE_CAPITALIZE = 2;
	const TRANSLATE_UPPER = 4;
	const TRANSLATE_LOWER = 8;
	
	private function __construct() { return false; }
	
	static function translate($token, $format = DevblocksPlatform::TRANSLATE_NONE) {
		$translate = DevblocksPlatform::getTranslationService();
		$string = $translate->_($token);
		
		switch($format) {
			case self::TRANSLATE_UCFIRST:
				return mb_ucfirst($string);
				break;
				
			case self::TRANSLATE_CAPITALIZE:
				return mb_convert_case($string, MB_CASE_TITLE);
				break;
				
			case self::TRANSLATE_UPPER:
				return mb_convert_case($string, MB_CASE_UPPER);
				break;
				
			case self::TRANSLATE_LOWER:
				return mb_convert_case($string, MB_CASE_LOWER);
				break;
				
			default:
				return $string;
				break;
		}
	}
	
	static function translateCapitalized($token) {
		return self::translate($token, DevblocksPlatform::TRANSLATE_CAPITALIZE);
	}
	
	static function translateLower($token) {
		return self::translate($token, DevblocksPlatform::TRANSLATE_LOWER);
	}

	static function uninstallPlugin($plugin_id) {
		if(null !== ($plugin = DevblocksPlatform::getPlugin($plugin_id))) {
			$plugin->uninstall();
			DevblocksPlatform::readPlugins(false);
		}
	}

	/**
	 * @param mixed $value
	 * @param string $type
	 * @param mixed $default
	 * @return mixed
	 * @test DevblocksPlatformTest
	 */
	static function importVar($value, $type=null, $default=null) {
		if(is_null($value))
			$value = $default;
		
		if(DevblocksPlatform::strStartsWith($type, 'array:')) {
			list($type, $array_cast) = explode(':', $type, 2);
		}
		
		// Sanitize input
		switch($type) {
			case 'array':
				if(!is_array($value)) {
					if(is_null($value))
						$value = array();
					else
						$value = array($value);
				}
				
				if(isset($array_cast))
					$value = DevblocksPlatform::sanitizeArray($value, $array_cast);
				break;
				
			case 'bit':
				$value = !empty($value) ? 1 : 0;
				break;
				
			case 'bool':
			case 'boolean':
				if(is_string($value) && in_array(DevblocksPlatform::strLower($value), array('true', 'false')))
					return (0 == strcasecmp($value, 'true')) ? true : false;
					
				if(is_string($value) && in_array(DevblocksPlatform::strLower($value), array('yes', 'no')))
					return (0 == strcasecmp($value, 'yes')) ? true : false;
				
				$value = !empty($value) ? true : false;
				break;
				
			case 'float':
				$value = floatval($value);
				break;
				
			case 'int':
			case 'integer':
				if(is_scalar($value)) {
					$value = intval($value);
				} else {
					$value = 0;
				}
				break;
				
			case 'string':
				if(is_bool($value))
					return $value ? 'true' : 'false';
				
				if(is_scalar($value)) {
					$value = strval($value);
				} else {
					$value = '';
				}
				break;
				
			case 'timestamp':
				if(!is_numeric($value)) {
					try {
						$value = strtotime($value);
					} catch(Exception $e) {}
				} else {
					$value = abs(intval($value));
				}
				break;
				
			default:
				settype($value, $type);
				break;
		}
		
		return $value;
	}
	
	/**
	 * @param mixed $var
	 * @param string $cast
	 * @param mixed $default
	 * @return mixed
	 * @test DevblocksPlatformTest
	 */
	static function importGPC($var, $cast=null, $default=null) {
		if (is_null($var) && !is_null($default)) {
			$var = $default;
		}

		if(!is_null($cast))
			$var = self::importVar($var, $cast, $default);
		
		return $var;
	}

	/**
	 * 
	 * @param integer $n The number to test
	 * @param integer $min Inclusive lower bounds
	 * @param integer $max Inclusive upper bounds
	 * @return integer
	 * @test DevblocksPlatformTest
	 */
	static function intClamp($n, $min, $max) {
		return min(max(intval($n), $min), $max);
	}
	
	/**
	 * 
	 * @param float $n The number to test
	 * @param float $min Inclusive lower bounds
	 * @param float $max Inclusive upper bounds
	 * @return float
	 * @test DevblocksPlatformTest
	 */
	static function floatClamp($n, $min, $max) {
		return min(max(floatval($n), $min), $max);
	}
	
	/**
	 * Zero fill and interpolate the series
	 * 
	 * @param array $array
	 * @param string $unit
	 * @param integer $step
	 * @param integer $limit
	 * @return array
	 */
	static function dateLerpArray(array $array, $unit, $step=1, $limit=10000) {
		if(empty($array))
			return [];
		
		$unit_original = $unit;
		
		if($unit == 'dayofmonth' || $unit == 'dayofweek') {
			$unit = 'day';
		} else if($unit == 'hourofday' || $unit == 'hourofdayofweek') {
			$unit = 'hour';
		} else if($unit == 'minute') {
			$unit = 'minute';
		} else if($unit == 'monthofyear') {
			$unit = 'month';
		} else if($unit == 'quarter') {
			$unit = 'day';
			$step = 90;
		} else if($unit == 'weekofyear' || $unit == 'week-sun') {
			$unit = 'week';
		}
		
		$timestamps = array_map(
			function($date_string) use ($unit, $unit_original) {
				try {
					if($unit == 'year' && is_numeric($date_string)) {
						$date_string .= '-01-01';
					} elseif ($unit_original == 'quarter') {
						$date_string = DevblocksPlatform::services()->date()->getDateFromYearQuarter($date_string);
					}
					
					$ts = new DateTime($date_string);
					
					if($unit_original == 'quarter') {
						DevblocksPlatform::noop();
					} else if($unit == 'month') {
						$ts->modify('first day of this month 00:00:00');
					}
					
					return $ts->getTimestamp();
				} catch (Exception $e) {
					return 0;
				}
			},
			$array
		);
		
		$ts = min($timestamps);
		$ts_end = max($timestamps);
		
		$values = [];
		
		try {
			$tick = new DateTime();
			$tick->setTimestamp($ts);
			
			if(false === ($interval = DateInterval::createFromDateString(sprintf('+%d %s', $step, $unit)))) {
				return [];
			}
			
		} catch (Exception $e) {
			return [];
		}
		
		$counter = 0;
		
		// Always advance in UTC to avoid DST issues
		while($tick->getTimestamp() <= $ts_end) {
			$values[] = $tick->getTimestamp();
			
			if($limit && ++$counter >= $limit)
				break;
			
			$tick->add($interval);
			
			if('quarter' == $unit_original)
				$tick->modify('last day of this month');
			
			if(end($values) == $tick->getTimestamp())
				$tick->add(DateInterval::createFromDateString(sprintf('+%d %s', $step+1, $unit)));
		}
		
		return $values;
	}
	
	/**
	 * 
	 * See: http://stackoverflow.com/questions/20903106/interpolating-colors-in-php
	 * 
	 * @param string $from_hex (e.g. FF0000)
	 * @param string $to_hex (e.g. 00FF00)
	 * @param float $ratio (0.0-1.0)
	 * @return string
	 */
	static function colorLerp($from_hex, $to_hex, $ratio): string {
		$from_hex = hexdec(ltrim($from_hex,'#'));
		$to_hex = hexdec(ltrim($to_hex,'#'));
		
		$from_r = $from_hex & 0xFF0000;
		$from_g = $from_hex & 0x00FF00;
		$from_b = $from_hex & 0x0000FF;
		$to_r = $to_hex & 0xFF0000;
		$to_g = $to_hex & 0x00FF00;
		$to_b = $to_hex & 0x0000FF;
		
		$lerp_r = intval($from_r + (($to_r - $from_r) * $ratio)) & 0xFF0000;
		$lerp_g = intval($from_g + (($to_g - $from_g) * $ratio)) & 0x00FF00;
		$lerp_b = intval($from_b + (($to_b - $from_b) * $ratio)) & 0x0000FF;
		
		$color = dechex($lerp_r | $lerp_g | $lerp_b);
		$color = str_pad($color, 6, '0', STR_PAD_LEFT);
		
		return '#' . DevblocksPlatform::strUpper($color);
	}
	
	static function colorLerpArray(array $colors) {
		if(!is_array($colors))
			return [];
		
		$len = count($colors);
		
		foreach($colors as $pos => $color) {
			if(!in_array($color, [null, '#FFFFFF']))
				continue;
			
			$from_color = '#FFFFFF';
			$to_color = '#FFFFFF';
			
			for($last=$pos-1; $last >= 0; $last--) {
				if($colors[$last] != '#FFFFFF') {
					$from_color = $colors[$last];
					break;
				}
			}
			
			for($next=$pos+1; $next < $len; $next++) {
				if($colors[$next] != '#FFFFFF') {
					$to_color = $colors[$next];
					break;
				}
			}
			
			$colors[$pos] = DevblocksPlatform::colorLerp($from_color, $to_color, ($pos-$last)/($next-$last));
		}
		
		return $colors;
	}
	
	/*
	 * @deprecated
	 */
	static function curlInit($url=null) {
		// The destination is vetted in curlExec() rather than here, and deliberately so: callers set
		// CURLOPT_URL on the handle after this returns, so a check made on $url alone would miss them.
		// curlExec() reads CURLINFO_EFFECTIVE_URL instead, which reflects whatever URL the handle
		// actually carries -- and re-checks it on every redirect hop.
		$ch = curl_init($url);
		curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 30);
		curl_setopt($ch, CURLOPT_TIMEOUT, 30);
		curl_setopt_array($ch, DevblocksHttpEgressFilter::getCurlProtocolOptions());

		return $ch;
	}
	
	/*
	 * @deprecated
	 */
	static function curlExec($ch, $follow=false, $return=true, $hops=0, bool $public_only=false) {
		// Proxy
		if(defined('DEVBLOCKS_HTTP_PROXY') && DEVBLOCKS_HTTP_PROXY) {
			curl_setopt($ch, CURLOPT_PROXY, DEVBLOCKS_HTTP_PROXY);
		}
		
		// Return transfer
		curl_setopt($ch, CURLOPT_RETURNTRANSFER, $return);
		
		// Refuse cloud credential endpoints. CURLINFO_EFFECTIVE_URL rather than a URL passed in,
		// because it reflects the URL the handle actually carries -- whether it came from curlInit()
		// or a later CURLOPT_URL -- and because this function recurses to follow redirects, so the
		// same check covers every hop.
		//
		// Returns false like a failed transfer rather than throwing: curl_exec()'s own contract is
		// what every caller here already handles, and a new exception type would surface as a fatal
		// in cron and OAuth paths.
		$effective_url = strval(curl_getinfo($ch, CURLINFO_EFFECTIVE_URL));
		
		if(!($vetted = DevblocksHttpEgressFilter::vetUrl($effective_url, $error))) {
			DevblocksPlatform::logError(
				sprintf('Refused to request %s: %s',
					$effective_url,
					$error
				)
			);
			
			return false;
		}

		// Callers opting in to public-only destinations (e.g. URLs a worker provides) get the same
		// per-hop check as the Guzzle path. An unresolvable host is refused, since it has no address to vet.
		if($public_only) {
			$is_public = !empty($vetted['ips']);

			foreach($vetted['ips'] as $ip) {
				if(!DevblocksHttpEgressFilter::isPublicIp($ip))
					$is_public = false;
			}

			if(!$is_public) {
				DevblocksPlatform::logError(
					sprintf('Refused to request %s: only public hosts are allowed',
						$effective_url
					)
				);

				return false;
			}
		}

		// Pin the addresses we vetted, as the Guzzle path does, so DNS can't be re-pointed at the
		// metadata service between our lookup and curl's own. Set on every hop, so each redirect
		// connects where its own check said. Skipped when proxied, since the proxy resolves.
		if(!(defined('DEVBLOCKS_HTTP_PROXY') && DEVBLOCKS_HTTP_PROXY) && !$vetted['ips']) {
			// (Security) Nothing of ours to pin, so curl would do its own lookup, which DNS could
			// answer with an address we never vetted
			DevblocksPlatform::logError(
				sprintf('Refused to request %s: %s could not be resolved',
					$effective_url,
					$vetted['host']
				)
			);
			
			return false;
			
		} else if(!(defined('DEVBLOCKS_HTTP_PROXY') && DEVBLOCKS_HTTP_PROXY) && $vetted['ips']) {
			$addresses = array_map(
				fn($ip) => str_contains($ip, ':') ? sprintf('[%s]', $ip) : $ip,
				$vetted['ips']
			);
			
			curl_setopt($ch, CURLOPT_RESOLVE, [
				sprintf('%s:%d:%s',
					$vetted['host'],
					$vetted['port'],
					implode(',', $addresses)
				),
			]);
		}
		
		// Follow redirects
		if($follow) {
			curl_setopt_array($ch, DevblocksHttpEgressFilter::getCurlProtocolOptions(true));
			$out = curl_exec($ch);
			$status = curl_getinfo($ch);
			
			// It's a 3xx redirect
			if(isset($status['redirect_url']) && $status['redirect_url'] && floor($status['http_code']/100) == 3) {
				// Bound the chain. This used to recurse without a cap, so a server answering 302 with
				// its own URL spun until the request died.
				if($hops >= DevblocksHttpEgressFilter::MAX_REDIRECTS) {
					DevblocksPlatform::logError(
						sprintf('Too many redirects (%d) requesting %s',
							$hops,
							$effective_url
						)
					);
					
					return false;
				}
				
				// The recursion is what re-runs the check above against the new target, so a redirect
				// into the metadata service is refused at the hop.
				curl_setopt($ch, CURLOPT_URL, $status['redirect_url']);
				return self::curlExec($ch, $follow, $return, $hops + 1, $public_only);
			}
			
			return $out;
		}
		
		return curl_exec($ch);
	}
	
	/**
	 * Returns a string as a regexp.
	 * "*bob" returns "/(.*?)bob/".
	 * @param string $string
	 * @param boolean $is_substring
	 * @return string
	 * @test DevblocksPlatformTest
	 */
	static function parseStringAsRegExp($string, $is_substring=false) {
		$pattern = str_replace(array('*'),'__any__', $string);
		$pattern = sprintf("/%s%s%s/i",
			!$is_substring ? '^' : '',
			str_replace(array('__any__'),'(.*?)', preg_quote($pattern)),
			!$is_substring ? '$' : ''
		);
		return $pattern;
	}
	
	/**
	 * Returns a formatted string as a number of bytes (e.g. 200M = 209715200)
	 *
	 * @param string $string
	 * @return integer|FALSE
	 * @test DevblocksPlatformTest
	 */
	static function parseBytesString($string) {
		if(is_numeric($string)) {
			return intval($string);
			
		} else {
			$matches = [];
			
			if(!preg_match('#(\d+)(.*)#', $string, $matches))
				return false;
			
			$value = intval($matches[1]);
			$unit = DevblocksPlatform::strLower(trim($matches[2]));
			
			switch($unit) {
				default:
				case 'b':
					return $value;
				case 'k':
				case 'kb':
					return $value * 1000;
				case 'kib':
					return $value * 1024;
				case 'm':
				case 'mb':
					return $value * pow(1000,2);
				case 'mib':
					return $value * pow(1024,2);
				case 'g':
				case 'gb':
					return $value * pow(1000,3);
				case 'gib':
					return $value * pow(1024,3);
				case 't':
				case 'tb':
					return $value * pow(1000,4);
				case 'tib':
					return $value * pow(1024,4);
			}
		}
	}
	
	/**
	 * 
	 * @param string $string
	 * @param boolean $keep_blanks
	 * @param boolean $trim_lines
	 * @return array
	 * @test DevblocksPlatformTest
	 */
	static function parseCrlfString($string, $keep_blanks=false, $trim_lines=true) {
		$string = strval($string);
		$string = str_replace("\r\n","\n",$string);
		$parts = preg_split("/[\r\n]/", $string);
		
		// Remove any empty tokens
		foreach($parts as $idx => $part) {
			$parts[$idx] = $trim_lines ? trim($part) : $part;
			if(!$keep_blanks && 0 == strlen($parts[$idx]))
				unset($parts[$idx]);
		}
		
		return $parts;
	}
	
	/**
	 * Parse HTTP header attribute strings, like: charset=utf-8
	 * 
	 * @param ?string $header_value
	 * @return boolean|array
	 */
	static function parseHttpHeaderAttributes(?string $header_value) {
		$results = [];
		
		if(
			!$header_value
			|| false == ($attributes = explode(';', $header_value)) 
			|| !is_array($attributes)
			)
			return false;
		
		foreach($attributes as $attribute) {
			list($k, $v) = array_map('trim', explode('=', $attribute, 2));
			$results[DevblocksPlatform::strLower($k)] = $v;
		}
		
		return $results;
	}
	
	/**
	 * 
	 * @param string $string
	 * @return array
	 * @test DevblocksPlatformTest
	 */
	static function parseAtMentionString($string) {
		$matches = [];
		
		//$string = "@Hildy Do you have time for this today?  If not, ask @Jeff, or @Darren.";
		preg_match_all('#(\@[A-Za-z0-9_\-\.]+)#', $string, $matches);
		
		if(is_array($matches) && isset($matches[1])) {
			return array_unique($matches[1]);
		}
		
		return false;
	}
	
	/**
	 * 
	 * @param string $string
	 * @return array|false
	 */
	static function parseGeoPointString($string, &$error=null) {
		$error = null;
		$is_latlong = true;
		
		if(!is_string($string)) {
			$error = 'Must be a string.';
			return false;
		}
		
		// Parse out POINT() wrapper
		if(DevblocksPlatform::strStartsWith($string, 'POINT(')) {
			$is_latlong = false;
			$string = trim(substr($string,5),'()');
		}
		
		$replacements = [
			' N' => '' ,
			' S' => '' ,
			' W' => '' ,
			' E' => '' ,
			'"' => '' ,
			', ' => ',' ,
			' ' => ',' ,
		];
		
		// Handle formatting
		$string = str_replace(array_keys($replacements), array_values($replacements), $string);
		
		if(false == (@$coords = DevblocksPlatform::parseCsvString($string))) {
			$error = 'Must be a set of (latitude,longitude) coordinates separated with a comma.';
			return false;
		}
		
		if(2 != count($coords)) {
			$error = 'Must be a set of (latitude,longitude) coordinates separated with a comma.';
			return false;
		}
		
		if($is_latlong) {
			list($latitude, $longitude) = array_pad($coords, 2, null);
		} else {
			list($longitude, $latitude) = array_pad($coords, 2, null);
		}
		
		if(!is_numeric($latitude) || $latitude < -90 || $latitude > 90) {
			$error = 'Latitude must be -90 to 90.';
			return false;
		}
		
		if(!is_numeric($longitude) || $longitude < -180 || $longitude > 180) {
			$error = 'Longitude must be -180 to 180.';
			return false;
		}
		
		return [
			'latitude' => floatval($latitude),
			'longitude' => floatval($longitude),
		];
	}
	
	/**
	 * 
	 * @param array $objects
	 * @return string[]
	 * @test DevblocksPlatformTest
	 */
	static function objectsToStrings($objects) {
		$strings = array();
		
		if(is_array($objects))
		foreach($objects as $k => $o) {
			$strings[$k] = (string) $o;
		}
		
		return $strings;
	}
	
	static function objectToArray($object) {
		return json_decode(json_encode($object), true);
	}
	
	static function objectsToArrays($objects) {
		$arrays = [];
		
		foreach($objects as $key => $object) {
			if(!is_object($object))
				continue;
			
			$arrays[$key] = self::objectToArray($object);
		}
		
		return $arrays;
	}
	
	/**
	 * 
	 * @param integer $version
	 * @param integer $sections
	 * @return string A dot-delimited version string
	 * @test DevblocksPlatformTest
	 */
	static function intVersionToStr($version, $sections=3) {
		// If it's not an even number length, pad with one 0 on the left (e.g. 709 -> 0709)
		if(1 == strlen($version) % 2)
			$version = '0' . $version;
		
		// If we don't have enough requested sections, pad the right.
		// We assume the given digits are always the most significant part of the version.
		$version = str_pad($version, $sections * 2, '0', STR_PAD_LEFT);
		$parts = str_split($version, 2);
		
		// Trim padded zeroes in a version section
		foreach($parts as $k => $v)
			$parts[$k] = intval($v);
		
		// Slice the version to the requested length
		$parts = array_slice($parts, 0, $sections);
		
		// Return as a dot-delimited string
		return implode('.', $parts);
	}
	
	static function arraySearchNoCase($needle, $haystack) {
		$haystack = array_map(
			function($e) {
				if(is_string($e))
					return DevblocksPlatform::strLower($e);
				
				return $e; 
			},
			$haystack
		);
		
		return array_search(DevblocksPlatform::strLower($needle), $haystack, true);
	}
	
	static function arrayInNoCase($key, $array) {
		return in_array(
			DevblocksPlatform::strLower($key),
			array_map(
				function($v) { 
					return is_string($v) ? DevblocksPlatform::strLower($v) : $v;
				},
				$array
			)
		);
	}
	
	static function arrayIsIndexed(array $array) {
		$len = count($array);
		
		// Ambiguous on empty arrays
		if(0 == $len)
			return null;
		
		return array_keys($array) === range(0, $len-1);
	}
	
	static function arrayPermutations(array $set) : array {
		// Empty set
		if(0 == count($set))
			return [];
		
		// Single item set
		if(1 == count($set))
			return [$set];
		
		$results = [];
		
		// Remove the first item and generate permutations for the rest
		foreach(array_keys($set) as $i) {
			$first = $set[$i];
			$rest = array_merge(array_slice($set,0, $i), array_slice($set, $i+1));
			
			foreach(self::arrayPermutations($rest) as $p)
				$results[] = array_merge([$first], $p);
		}
		
		return $results;
	}
	
	static function arrayDictSet($var, $path, $val, $delim=null) {
		if(empty($var))
			$var = is_array($var) ? [] : new stdClass();
		
		$parts = explode($delim ?? '.', $path);
		$ptr =& $var;
		
		if(is_array($parts))
		foreach($parts as $part) {
			$part = str_replace('{DOT}', '.', $part);
			
			if('[]' == $part) {
				if(is_array($ptr))
					$ptr =& $ptr[];
				
			} elseif(is_array($ptr)) {
				if(!isset($ptr[$part]))
					$ptr[$part] = [];

				$ptr =& $ptr[$part];
				
			} elseif(is_object($ptr)) {
				if(!isset($ptr->$part))
					$ptr->$part = [];
				
				$ptr =& $ptr->$part;
			}
		}
		
		$ptr = $val;
		
		return $var;
	}
	
	static function arrayDictUnset($var, $paths) {
		if(empty($var))
			$var = is_array($var) ? [] : new stdClass();
		
		if(!is_array($paths)) {
			if(!is_null($paths)) {
				$paths = [$paths];
			} else {
				$paths = [];
			}
		}
		
		foreach($paths as $path) {
			$parts = explode('.', $path);
			
			if (empty($path) || 0 == count($parts))
				continue;
			
			$parts_last_idx = array_slice(array_keys($parts), -1)[0];
			$ptr =& $var;
			
			if(is_array($parts))
			foreach ($parts as $part_idx => $part) {
				$part = str_replace('{DOT}', '.', $part);
				
				if (is_array($ptr)) {
					if (!isset($ptr[$part]))
						continue;
					
					if ($part_idx == $parts_last_idx) {
						unset($ptr[$part]);
					} else {
						$ptr =& $ptr[$part];
					}
					
				} elseif (is_object($ptr)) {
					if (!isset($ptr->$part))
						continue;
					
					if ($part_idx == $parts_last_idx) {
						unset($ptr->$part);
					} else {
						$ptr =& $ptr->$part;
					}
				}
			}
		}
		
		return $var;
	}
	
	static function arrayBuildQueryString(array $args, $sort=true, $fix_numeric_indices=true) {
		if($sort)
			ksort($args);
		
		$str = http_build_query($args, '', '&', PHP_QUERY_RFC3986);
		
		// Fix numeric indices
		if($fix_numeric_indices)
			$str = preg_replace('#%5B[0-9]+%5D#simU', '%5B%5D', $str);
		
		return $str;
	}
	
	static function strParseQueryString($string) : array {
		if(empty($string))
			return [];
		
		$tuples = explode('&', $string);
		$vars = [];
		
		foreach($tuples as $tuple) {
			list($key, $value) = array_pad(explode('=', $tuple), 2, null);
			
			if(empty($key))
				continue;
			
			$key = urldecode($key);
			$value = urldecode($value);
			
			// Rewrite field[key] to field.key
			$key = str_replace('.', '{DOT}', $key);
			$key = preg_replace('#\[(.+?)\]#', '.\1', $key);
			$key = preg_replace('#\[\]#', '.[]', $key);
			$vars = DevblocksPlatform::arrayDictSet($vars, $key, $value);
		}
		
		return $vars;
	}
	
	static function strUpper($string) {
		return mb_convert_case($string, MB_CASE_UPPER);
	}
	
	static function strTitleCase($string) {
		return mb_convert_case(strval($string), MB_CASE_TITLE);
	}
	
	static function strUpperFirst($string, $lower_rest=false) {
		if(is_array($string)) {
			$string = implode(', ', $string);
		} elseif (!is_string($string)) {
			$string = strval($string) ?: '';
		}
		
		if($lower_rest)
			$string = mb_strtolower($string);
		
		return mb_strtoupper(mb_substr($string, 0, 1)) . mb_substr($string, 1);
	}
	
	static function strLower($string) {
		if(is_array($string)) {
			$string = implode(', ', $string);
		} elseif (!is_string($string)) {
			$string = strval($string) ?: '';
		}
		
		return mb_convert_case($string, MB_CASE_LOWER);
	}
	
	/*
	 * Subsequence match -- the query's characters appear in $text in order, not necessarily contiguous, so
	 * `linadd` matches `links.address`. Case-insensitive; an empty query matches everything.
	 *
	 * A port of `CerbUI.editorCore.match(text, query, 'subsequence')` (`resources/js/cerb-ui/editor-core.js`),
	 * used by suggestion endpoints so the server narrows a list exactly as the editor menu does. A stricter
	 * server-side predicate (e.g. a substring test) drops candidates the client would have matched.
	 */
	static function strMatchSubsequence($text, $query) : bool {
		$query = self::strLower($query);
		
		if('' === $query)
			return true;
		
		$text = self::strLower($text);
		
		$qi = 0;
		$qlen = strlen($query);
		
		for($ti = 0, $tlen = strlen($text); $ti < $tlen && $qi < $qlen; $ti++)
			if($text[$ti] === $query[$qi])
				$qi++;
		
		return $qi === $qlen;
	}
	
	static function strStartsWith($string, $prefixes, $case_sensitive=true) {
		if(!is_string($string))
			$string = strval($string);

		if(!is_array($prefixes))
			$prefixes = [$prefixes];
		
		foreach($prefixes as $prefix) {
			if($case_sensitive) {
				if(0 == strcmp(substr($string, 0, strlen($prefix)), $prefix))
					return $prefix;
			} else {
				if(0 == strcasecmp(substr($string, 0, strlen($prefix)), $prefix))
					return $prefix;
			}
		}
		
		return false;
	}
	
	static function strEndsWith($string, $suffixes, $case_sensitive=true) {
		if(!is_string($string))
			$string = strval($string);
		
		if(!is_array($suffixes))
			$suffixes = [$suffixes];
		
		foreach($suffixes as $suffix) {
			if($case_sensitive) {
				if(0 == strcmp(substr($string, -strlen($suffix)), $suffix))
					return $suffix;
			} else {
				if(0 == strcasecmp(substr($string, -strlen($suffix)), $suffix))
					return $suffix;
			}
		}
		
		return false;
	}
	
	static function strTrimStart($string, $prefixes) {
		if(!is_string($string))
			$string = strval($string);
		
		if(!is_array($prefixes))
			$prefixes = [$prefixes];
		
		while ($prefix = DevblocksPlatform::strStartsWith($string, $prefixes)) {
			$string = substr($string, strlen($prefix));
		}
		
		return $string;
	}
	
	static function strTrimEnd($string, array $suffixes = []) {
		if(!is_string($string))
			$string = strval($string);
		
		if(!is_array($suffixes))
			$suffixes = [$suffixes];
		
		while ($suffix = DevblocksPlatform::strEndsWith($string, $suffixes)) {
			$string = substr($string, 0, -strlen($suffix));
		}
		
		return $string;
	}
	
	static function strIsListItem($string) {
		if(!is_string($string))
			$string = strval($string);
		
		// Is it using a typical list item delimiter to start?
		if(DevblocksPlatform::strStartsWith(ltrim($string), ['*','-','#']))
			return true;
		
		if(preg_match('/^\(*\d+\.*\)*/', ltrim($string)))
			return true;
		
		return false;
	}
	
	/**
	 * 
	 * @param string $version
	 * @param integer $sections
	 * @return integer
	 * @test DevblocksPlatformTest
	 */
	static function strVersionToInt($version, $sections=3) {
		$parts = explode('.', $version);
		
		// Trim versions with too many significant places
		if(count($parts) > $sections)
			$parts = array_slice($parts, 0, $sections);
		
		// Pad versions with too few significant places
		while(count($parts) < $sections)
			array_push($parts, '0');
			
		$v = 0;
		$multiplier = 1;
		foreach(array_reverse($parts) as $part) {
			$v += intval($part)*$multiplier;
			$multiplier *= 100;
		}
		
		return intval($v);
	}
	
	/**
	 * 
	 * @param string|int $bits
	 * @return int|false
	 */
	static function strBitsToInt($bits) {
		$is_negative = false;
		
		// Handle int param
		if(is_numeric($bits)) {
			$bits = intval($bits);
			
		// Handle string param
		} else if(is_string($bits)) {
			$parts = explode(' ', $bits, 2);
			
			switch(count($parts)) {
				case 1:
					$bits = intval($parts[0]);
					break;
					
				case 2:
					$value = intval($parts[0]);
					
					switch(DevblocksPlatform::strLower($parts[1])) {
						case 'byte':
						case 'bytes':
							$bits = intval($value) * 8;
							break;
							
						case 'bit':
						case 'bits':
							break;
							
						default:
							return false;
							break;
					}
					break;
				
				default:
					return false;
					break;
			}
		}
		
		@$bits = intval($bits);
		
		if($bits < 0) {
			$is_negative = true;
			$bits = abs($bits);
		}
		
		// 32-bit overflow?
		$max_bits = (PHP_INT_SIZE * 8)-1; // PHP ints are always signed
		if($bits > $max_bits)
			$bits = $max_bits;
		
		// 2^63 and up overflow PHP_INT_MAX, so pow() would return a float;
		// clamp to the representable signed range so callers always get an int
		if($bits >= $max_bits)
			return $is_negative ? PHP_INT_MIN : PHP_INT_MAX;

		$int = pow(2, $bits);

		if($is_negative) {
			$int *= -1;
		}

		return intval($int);
	}
	
	/**
	 * 
	 * @param string $a
	 * @param string $b
	 * @param string $oper
	 * @return bool
	 * @test DevblocksPlatformTest
	 */
	public static function compareStrings($a, $b, $oper) {
		@$not = (substr($oper, 0, 1) == '!');
		@$oper = ltrim($oper, '!');
		
		$pass = false;
		
		switch($oper) {
			case '=':
			case 'is':
				$pass = (0==strcasecmp($a, $b));
				break;
			case 'like':
				$regexp = DevblocksPlatform::strToRegExp($b);
				$pass = @preg_match($regexp, $a);
				break;
			case 'contains':
				$pass = (false !== stripos($a, $b)) ? true : false;
				break;
			case 'regexp':
				$pass = @preg_match($b, $a);
				break;
		}
		
		return ($not) ? !$pass : $pass;
	}
	
	/**
	 * Return a string as a regular expression, parsing * into a non-greedy
	 * wildcard, etc.
	 *
	 * @param string $arg
	 * @param boolean $is_partial
	 * @param boolean $escape
	 * @param boolean $wrap
	 * @param string $extra_flags
	 * @return string
	 * @test DevblocksPlatformTest
	 */
	static function strToRegExp($arg, $is_partial=false, $escape=true, $wrap=true, $extra_flags='') {
		$arg = str_replace(array('*'),array('__WILD__'),$arg);
		$flags = 'i' . $extra_flags;
		
		return sprintf("%s%s%s%s%s",
			($wrap ? '/' : ''),
			($is_partial ? '' : '^'),
			str_replace(array('__WILD__','/'),array('(.*?)','\/'), $escape ? preg_quote($arg) : $arg),
			($is_partial ? '' : '$'),
			($wrap ? ('/'.$flags) : '')
		);
	}
	
	/**
	 * Return a string with only its alphanumeric characters
	 *
	 * @param string $arg
	 * @param string $also
	 * @param string $replace
	 * @return string
	 * @test DevblocksPlatformTest
	 */
	static function strAlphaNum($arg, $also='', $replace='') {
		$arg = $arg ?? '';
		$also = $also ?? '';
		$replace = $replace ?? '';
		
		if(!is_scalar($arg))
			return '';
		
		if(is_null($also))
			$also = '';
		
		return preg_replace("/[^A-Z0-9" . preg_quote($also, '/') . "]/i", $replace, $arg);
	}
	
	/**
	 * Return a string with only its numeric characters
	 *
	 * @param string $arg
	 * @param string $also
	 * @param string $replace
	 * @return string
	 * @test DevblocksPlatformTest
	 */
	static function strNum($arg, $also=null, $replace="") {
		return preg_replace("/[^0-9" . preg_quote($also ?? '', '/') . "]/i", $replace, $arg);
	}
	
	/**
	 * 
	 * @param string $string
	 * @param ?string $from_encoding
	 * @return string
	 * @test DevblocksPlatformTest
	 */
	static function strUnidecode(string $string, string $from_encoding = 'utf-8') : string {
		if(0 == strlen($string))
			return '';
		
		$out = '';
		$from_encoding = $from_encoding ?: mb_detect_encoding($string);
		$string = mb_convert_encoding($string, "UCS-4BE", $from_encoding);

		// Convert UTF-8 string to UCS-4BE before unpacking
		while('' !== ($part = mb_substr($string, 0, 25000, 'UCS-4BE')) && 0 !== mb_strlen($part)) {
			$string = mb_substr($string, mb_strlen($part), null, 'UCS-4BE');
			
			$unpack = unpack("N*", $part);
			
			foreach($unpack as $v) {
				$out .= self::_strUnidecodeLookup($v);
			}
			
			unset($unpack);
		}

		return $out;
	}
	
	/**
	 * 
	 * @param string $str
	 * @return string
	 * @test DevblocksPlatformTest
	 */
	static function strBase32Encode($str) {
		// RFC-4648
		$alphabet = "ABCDEFGHIJKLMNOPQRSTUVWXYZ234567";
		$binary = '';
		$output = '';
		$quantum = 0;
		
		// Read each ASCII character as binary octets
		foreach(str_split($str, 1) as $letter) {
			$binary .= sprintf("%08b", ord($letter));
		}
		
		// Rechunk the octets to 5-bit
		foreach(str_split($binary, 5) as $bits) {
			$quantum += strlen($bits);
			$bits = str_pad($bits, 5, '0');
			$output .= $alphabet[bindec($bits)];
		}
		
		// If our last quantum is less than 40 bits, pad
		// [TODO] There's likely a more logical way to do this
		switch($quantum % 40) {
			case 8:
				$output .= '======';
				break;
			case 16:
				$output .= '====';
				break;
			case 24:
				$output .= '===';
				break;
			case 32:
				$output .= '=';
				break;
		}
		
		return $output;
	}
	
	/**
	 * 
	 * @param string $str
	 * @param boolean $as_string
	 * @return string
	 * @test DevblocksPlatformTest
	 */
	static function strBase32Decode($str, $as_string=false) {
		// RFC-4648
		$alphabet = "ABCDEFGHIJKLMNOPQRSTUVWXYZ234567";
		$binary = '';
		$output = '';
		$pads = 0;
		
		// Iterate each letter of base32
		foreach(str_split(DevblocksPlatform::strUpper($str), 1) as $letter) {
			// If padding, skip
			if($letter == '=') {
				$pads++;
				continue;
			}
	
			// Append the letter's position (0-31) as 5 bits (2^5) in binary
			$binary .= sprintf("%05b", strpos($alphabet, $letter));
		}
	
		// Split the new binary string into 8-bit octets
		foreach(str_split($binary, 8) as $byte) {
			// Skip empty octets
			if($byte == '00000000') {
				$output .= "\0";
				continue;
			}
			
			// Concat the corresponding ASCII char for each octet
			$output .= chr(bindec($byte));
		}
		
		if($as_string)
			$output = trim($output);
		
		return $output;
	}
	
	static private $_purifier_configs = null;
	
	static function purifyHTMLOptions($inline_css=false, $untrusted=true, $unstyled=false, array $filters=[]) {
		// Filters are added to the shared config, so each combination of filters needs its own
		$filters_key = implode(',', array_map(fn($filter) => get_class($filter), $filters));
		
		$config = self::$_purifier_configs[$inline_css][$untrusted][$unstyled][$filters_key] ?? null;
		
		if(!$config) {
			$config = HTMLPurifier_Config::createDefault();
			$config->set('Core.ConvertDocumentToFragment', true);
			$config->set('HTML.Doctype', 'HTML 4.01 Transitional');
			$config->set('CSS.AllowTricky', true);
			$config->set('Attr.EnableID', true);
			//$config->set('HTML.TidyLevel', 'light');
			
			if($untrusted) {
				$config->set('HTML.TargetBlank', true);
				//$config->set('HTML.TargetNoreferrer', true);
				//$config->set('HTML.TargetNoopener', true);
			}
			
			// Remove class attributes if we inlined CSS styles
			if($inline_css) {
				$config->set('HTML.ForbiddenAttributes', array(
					'class',
				));
			}
			
			if($unstyled) {
				$config->set('CSS.ForbiddenProperties', [
					'background',
					'background-color',
					'border-color',
					'color',
					'filter',
					'opacity',
				]);
			}
			
			$config->set('URI.Host', DevblocksPlatform::getHostname());
			
			$config->set('URI.AllowedSchemes', array(
				'data' => true,
				'ftp' => true,
				'http' => true,
				'https' => true,
				'mailto' => true,
				'news' => true,
				'tel' => true,
			));
			
			$dir_htmlpurifier_cache = APP_TEMP_PATH . '/htmlpurifier-cache/';
			
			if(!is_dir($dir_htmlpurifier_cache)) {
				mkdir($dir_htmlpurifier_cache, 0755, true);
			}
			
			$config->set('Cache.SerializerPath', $dir_htmlpurifier_cache);
			
			$def = $config->getHTMLDefinition(true);
			
			// Allow Cerb data-* markup
			$def->info_global_attr['data-autocomplete'] = new HTMLPurifier_AttrDef_Integer();
			$def->info_global_attr['data-behavior-id'] = new HTMLPurifier_AttrDef_Integer();
			$def->info_global_attr['data-cerb-external-link'] = new HTMLPurifier_AttrDef_Text();
			$def->info_global_attr['data-cerb-syntax'] = new HTMLPurifier_AttrDef_Text();
			$def->info_global_attr['data-context'] = new HTMLPurifier_AttrDef_Text();
			$def->info_global_attr['data-context-id'] = new HTMLPurifier_AttrDef_Integer();
			$def->info_global_attr['data-interaction'] = new HTMLPurifier_AttrDef_Text();
			$def->info_global_attr['data-interaction-params'] = new HTMLPurifier_AttrDef_Text();
			$def->info_global_attr['data-query'] = new HTMLPurifier_AttrDef_Text();
			$def->info_global_attr['data-query-required'] = new HTMLPurifier_AttrDef_Text();
			
			// Allow basic buttons
			$html_button = $def->addElement(
				'button',
				'Inline',
				'Flow',
				'Common',
				[
					'type' => 'Enum#button'
				]
			);
			$html_button->excludes = ['a','Formctrl','form','isindex','fieldset','iframe'];
			
			// If sanitizing links, add the `data-cerb-external-link` attrib using a pre-filter
			foreach($filters as $filter) {
				if($filter instanceof Cerb_HTMLPurifier_URIFilter_Email)
					$config->getHTMLDefinition()->info['a']->attr_transform_pre[] = new Cerb_HTMLPurifier_AttrTransform_ExternalLink();
			}
			
			self::$_purifier_configs[$inline_css][$untrusted][$unstyled][$filters_key] = $config;
		}
		
		return $config;
	}
	
	/**
	 * 
	 * @param string $dirty_html
	 * @param boolean $inline_css
	 * @param boolean $is_untrusted
	 * @param array $filters
	 * @return string
	 * @test DevblocksPlatformTest
	 */
	static function purifyHTML($dirty_html, $inline_css=false, $is_untrusted=true, array $filters=[], $unstyled=false) {
		// If we're passed a file pointer, load the literal string
		if(is_resource($dirty_html)) {
			$fp = $dirty_html;
			$dirty_html = null;
			while(!feof($fp))
				$dirty_html .= fread($fp, 4096);
		}
		
		// Handle inlining CSS
		if($inline_css) {
			if($dirty_html) {
				$css_converter = new CssToInlineStyles();
				try {
					$cleaned_html = $css_converter->convert($dirty_html);
				} catch (Throwable) {
					$cleaned_html = $dirty_html;
				} finally {
					$dirty_html = $cleaned_html;
				}
			}
		}
		
		$config = self::purifyHTMLOptions($inline_css, $is_untrusted, $unstyled, $filters);
		
		// Only add the script when this call protects links. It includes the session's CSP nonce.
		$with_onclick = false;
		
		if($filters) {
			foreach ($filters as $filter) {
				$config->getURIDefinition()->addFilter($filter, $config);
				
				if($filter instanceof Cerb_HTMLPurifier_URIFilter_Email)
					$with_onclick = $filter->hasOnClick();
			}
		}
		
		$purifier = new HTMLPurifier($config);
		
		$html = $purifier->purify($dirty_html);
		
		// Add a script block if we have protected URLs
		if($with_onclick && str_contains($html, '#cerb-external-link')) {
			$script_uid = uniqid('script');
			$html = sprintf(
				'%s'.
				'<script nonce="%s" id="%s" type="text/javascript">{'.
				'$("#%s").parent().find("a[href=\"#cerb-external-link\"]").each(function(){let $link=$(this);'.
				'if($link.text() === $link.attr("data-cerb-external-link")){'.
				'$link.attr("href", $link.attr("data-cerb-external-link")).attr("target","_blank");'.
				'}else{'.
				'$link.attr("href",null).on("click", Devblocks.onClickExternalLink);'.
				'}});'.
				'}</script>',
				$html,
				DevblocksPlatform::strEscapeHtml(DevblocksPlatform::getRequestNonce()),
				DevblocksPlatform::strEscapeHtml($script_uid),
				DevblocksPlatform::strEscapeHtml($script_uid),
			);
		}
		
		return $html;
	}
	
	/**
	 * 
	 * @param string $text
	 * @return string
	 * @test DevblocksPlatformTest
	 */
	static function parseMarkdown($text, $safeMode=false, $externalLinks=false) {
		$text = strval($text);
		
		$config = [
			'html_input' => $safeMode ? 'escape' : 'allow',
			'allow_unsafe_links' => !$safeMode,
			'max_nesting_level' => 100,
			'renderer' => [
				'soft_break' => '<br />',
			],
		];
		
		if(!$safeMode) {
			$config['disallowed_raw_html'] = [
				'disallowed_tags' => [
					'title',
					'textarea',
					'style',
					'xmp',
					'iframe',
					'noembed',
					'noframes',
					'script',
					'plaintext'
				],
			];
		}
		
		if($externalLinks) {
			$config['external_link'] = [
				'internal_hosts' => [
					DevblocksPlatform::getHostname(),
				],
				'open_in_new_window' => true,
				'nofollow' => '',
				'noopener' => 'external',
				'noreferrer' => 'external',
			];
		}

		$environment = new Environment($config);
		$environment->addExtension(new CommonMarkCoreExtension());
		$environment->addExtension(new GithubFlavoredMarkdownExtension());
		$environment->addExtension(new AttributesExtension());
		
		if($externalLinks) {
			$environment->addExtension(new ExternalLinkExtension());
		}
		
		$converter = new MarkdownConverter($environment);
		
		try {
			$text = $converter->convert($text);
		} catch (Throwable) {
			$text = '';
		}
		
		return (string) $text;
	}
	
	static function parseXml($xml_string) : false|SimpleXMLElement {
		$use_errors = libxml_use_internal_errors(true);
		
		$xml = simplexml_load_string($xml_string);
		
		libxml_use_internal_errors($use_errors);
		
		if(false === $xml)
			return false;
		
		return $xml;
	}
	
	static function parseRss($url, bool $public_only=false) {
		// Handle 'feed://' scheme
		if(preg_match('/^feed\:/', $url)) {
			$url = preg_replace("/^feed\:\/\//","http://", $url);
			$url = preg_replace("/^feed\:/","", $url);
		}
		
		if(extension_loaded("curl")) {
			$ch = DevblocksPlatform::curlInit();
			curl_setopt($ch, CURLOPT_URL, $url);
			curl_setopt($ch, CURLOPT_HEADER, false);

			$user_agent = 'Cerb ' . APP_VERSION . ' (Build ' . APP_BUILD . ')';
			curl_setopt($ch, CURLOPT_USERAGENT, $user_agent);
			
			$data = DevblocksPlatform::curlExec($ch, true, public_only: $public_only);
			unset($ch);
			
		} else {
			$logger = DevblocksPlatform::services()->log();
			$logger->error("[Platform] 'curl' extension is not enabled. Can not load a URL.");
			return;
		}
		
		if(empty($data))
			return true;
		
		if(!($xml = self::parseXml($data)))
			return false;
			
		$root_tag = DevblocksPlatform::strLower(dom_import_simplexml($xml)->tagName);
		
		if('feed'==$root_tag && count($xml->entry)) { // Atom
			$feed = array(
				'title' => (string) $xml->title,
				'url' => $url,
				'items' => [],
			);
			
			if(!count($xml))
				return $feed;
	
			foreach($xml->entry as $entry) {
				$id = (string) $entry->id;
				$date = (string) $entry->published;
				$title = (string) $entry->title;
				$content = (string) $entry->summary;
				$link = '';

				// Fallbacks
				if(empty($date))
					$date = (string) $entry->updated;

				$date_timestamp = strtotime($date);
				$matches = [];
					
				// Link as the <id> element
				if(preg_match("/^(.*)\:\/\/(.*$)/i", $id, $matches)) {
					$link = $id;
				// Link as 'alternative' attrib
				} elseif(count($entry->link)) {
					foreach($entry->link as $link) {
						if(0==strcasecmp('alternate',(string)$link['rel'])) {
							$link = (string) $link['href'];
							break;
						}
					}
				}
				
				$feed['items'][] = array(
					'date' => empty($date_timestamp) ? time() : $date_timestamp,
					'link' => $link,
					'title' => $title,
					'content' => $content,
				);
			}
			
		} elseif('rdf:rdf'==$root_tag && count($xml->item)) { // RDF
			$feed = array(
				'title' => (string) $xml->channel->title,
				'url' => $url,
				'items' => array(),
			);
			
			if(!count($xml))
				return $feed;
	
			foreach($xml->item as $item) {
				$date = (string) $item->pubDate;
				$link = (string) $item->link;
				$title = (string) $item->title;
				$content = (string) $item->description;
				
				$date_timestamp = strtotime($date);
				
				$feed['items'][] = array(
					'date' => empty($date_timestamp) ? time() : $date_timestamp,
					'link' => $link,
					'title' => $title,
					'content' => $content,
				);
			}
			
		} elseif('rss'==$root_tag && count($xml->channel->item)) { // RSS
			$feed = array(
				'title' => (string) $xml->channel->title,
				'url' => $url,
				'items' => array(),
			);
			
			if(!count($xml))
				return $feed;
	
			foreach($xml->channel->item as $item) {
				$date = (string) $item->pubDate;
				$link = (string) $item->link;
				$title = (string) $item->title;
				$content = (string) $item->description;

				$date_timestamp = strtotime($date);
				
				$feed['items'][] = array(
					'date' => empty($date_timestamp) ? time() : $date_timestamp,
					'link' => $link,
					'title' => $title,
					'content' => $content,
				);
			}
		}

		if(empty($feed))
			return false;
		
		return $feed;
	}
	
	public static function strTruncate($string, int $length) {
		return DevblocksPlatform::services()->string()->truncate($string, $length);
	}
	
	static function strEscapeHtml($string) {
		$string = strval($string);
		
		if(0 == strlen($string))
			return '';
		
		return htmlentities($string, ENT_QUOTES, LANG_CHARSET_CODE);
	}

	static function strToInitials($string) {
		$string = strval($string);
		
		$strings = explode(' ', $string);
		
		// Two parts max
		if(count($strings) > 2)
			$strings = array(reset($strings), end($strings));
		
		array_walk($strings, function(&$string) {
			$string = substr($string,0,1);
		});
		
		return implode('', $strings);
	}
	
	/**
	 * Returns a string as alphanumerics delimited by underscores.
	 * For example: "Devs: 1000 Ways to Improve Sales" becomes
	 * "devs-1000-ways-to-improve-sales", which is suitable for
	 * displaying in a URL of a blog, faq, etc.
	 *
	 * @param string $str
	 * @return string
	 * @test DevblocksPlatformTest
	 */
	static function strToPermalink($string, $spaces_as='-') {
		$string = strval($string);
		
		if(0 == strlen($string))
			return '';
		
		// Unidecode
		$string = DevblocksPlatform::strUnidecode($string, LANG_CHARSET_CODE);
		
		// Remove certain marks
		$string = preg_replace('#[\'\"]#', '', $string);
		
		// Strip all punctuation to underscores
		$string = preg_replace('#[^a-zA-Z0-9\+\.\-_\(\)]#', $spaces_as, $string);
			
		// Collapse all underscores to singles
		$string = preg_replace(('#' . $spaces_as . $spaces_as . '+#'), $spaces_as, $string);
		
		return rtrim($string, $spaces_as);
	}
	
	/**
	 * 
	 * @param string $string
	 * @return string
	 * @test DevblocksPlatformTest
	 */
	static function strToHyperlinks($string, $as_html=true) {
		// Bail out if we're asked to auto-hyperlink a huge block of text
		if(strlen($string) > 100000)
			return $string;
		
		$replacements = [];
		
		if($as_html)
			$string = html_entity_decode($string, ENT_QUOTES, LANG_CHARSET_CODE);
		
		// Detect Markdown links
		$out = preg_replace_callback('@\[(.*?)\]\((.*?)\)@', function($matches) use ($as_html, &$replacements) {
			// If the label matches the link
			if(rtrim($matches[1],'/') == rtrim($matches[2],'/'))
				return $matches[2];
			
			$url_label = $matches[1];
			$url = $matches[2];
			
			// Ignore if dimensions (100,200)
			if(preg_match('/^\d+,\d+$/', $url))
				return $matches[0];
			
			return sprintf('%s <%s>',
				$url_label,
				$url
			);
		}, $string);
		
		// See: https://daringfireball.net/2010/07/improved_regex_for_matching_urls
		// See: https://gist.github.com/gruber/249502#gistcomment-1328838
		// Gruber2/cscott
		$out = preg_replace_callback('/\b((?:[a-z][\w\-]+:(?:\/{1,3}|[a-z0-9%])|www\d{0,3}[.]|[a-z0-9.\-]+[.][a-z]{2,4}\/)(?:[^\s()<>]|\((?:[^\s()<>]|(?:\([^\s()<>]+\)))*\))+(?:\((?:[^\s()<>]|(?:\([^\s()<>]+\)))*\)|[^\s`!()\[\]{};:\'".,<>?«»“”‘’]))/i', function($matches) use ($as_html, &$replacements) {
			// Ignore if it contains a : but not ://
			if(false !== strpos($matches[1], ':') && false === strpos($matches[1], '://')) {
				return $matches[1];
			}

			// (Security) Only link web URLs, leaving other schemes as plain text
			if(
				preg_match('#^([a-z][\w\-]*)://#i', $matches[1], $scheme_matches)
				&& !in_array(strtolower($scheme_matches[1]), ['http', 'https', 'ftp', 'ftps', 'sftp'])
			) {
				return $matches[0];
			}

			$token = sprintf('{{{URL_%d}}}', count($replacements));
			$url = $url_label = $matches[0];
			
			// If we don't have a protocol, default to http://
			if(false === strpos($url, '://'))
				$url = 'http://' . $url;
			
			$replacements[$token] = sprintf('<a href="%s" target="_blank" rel="noopener noreferrer">%s</a>',
				$as_html ? htmlentities($url, ENT_QUOTES, LANG_CHARSET_CODE) : $url,
				$as_html ? htmlentities($url_label, ENT_QUOTES, LANG_CHARSET_CODE) : $url_label
			);
			
			return $token;
		}, $out);
		
		if(is_null($out)) {
			$out = $string;
		}
		
		if($as_html)
			$out = htmlentities($out, ENT_QUOTES, LANG_CHARSET_CODE);
		
		// Single pass, so a link's own text can't pull in the markup of another link
		$out = strtr($out, $replacements);
		
		return $out;
	}
	
	/**
	 * 
	 * @param string $string
	 * @param integer $length
	 * @param string $empty
	 * @return string
	 * @test DevblocksPlatformTest
	 */
	static function strSecsToString($string, $length=0, string $empty='0 secs'): string {
		if(empty($string) || !is_numeric($string))
			return $empty;
		
		$blocks = [
			'year' => 52*7*24*60*60,
			'month' => 365*24*60*60/12,
			'week' => 7*24*60*60,
			'day' => 24*60*60,
			'hour' => 60*60,
			'min' => 60,
			'sec' => 1,
		];
		
		$secs = intval($string);
		$output = [];
		
		foreach($blocks as $label => $increment) {
			$n = floor($secs/$increment);
			$secs -= ($n * $increment);
			
			if(!empty($n))
				$output[] = sprintf("%d %s%s",
					$n,
					$label,
					($n==1) ? '' : 's'
				);
		}
		
		if(!empty($length))
			$output = array_slice($output, 0, $length);
		
		return implode(', ', $output);
	}
	
	/**
	 *
	 * @param string $string
	 * @param boolean $is_delta
	 * return string
	 * @test DevblocksPlatformTest
	 */
	static function strPrettyTime($string, $is_delta=false) {
		if(empty($string) || !is_numeric($string))
			return '';
		
		if(!$is_delta) {
			$diffsecs = time() - intval($string);
		} else {
			$diffsecs = intval($string);
		}
		
		$whole = '';

		// Prefix
		if($is_delta) {
			if($diffsecs > 0)
				$whole .= '+';
			elseif($diffsecs < 0)
				$whole .= '-';
		}
		
		// The past
		if($diffsecs >= 0) {
			if($diffsecs >= 31557600) { // years
				$whole .= round($diffsecs/31557600).' year';
			} elseif($diffsecs >= 2592000) { // mo
				$whole .= round($diffsecs/2592000).' month';
			} elseif($diffsecs >= 86400) { // days
				$whole .= round($diffsecs/86400).' day';
			} elseif($diffsecs >= 3600) { // hours
				$whole .= floor($diffsecs/3600).' hour';
			} elseif($diffsecs >= 60) { // mins
				$whole .= floor($diffsecs/60).' min';
			} elseif($diffsecs >= 0) { // secs
				$whole .= $diffsecs.' sec';
			}
			
		} else { // The future
			if($diffsecs <= -31557600) { // years
				$whole .= round($diffsecs/-31557600).' year';
			} elseif($diffsecs <= -2592000) { // mo
				$whole .= round($diffsecs/-2592000).' month';
			} elseif($diffsecs <= -86400) { // days
				$whole .= round($diffsecs/-86400).' day';
			} elseif($diffsecs <= -3600) { // hours
				$whole .= floor($diffsecs/-3600).' hour';
			} elseif($diffsecs <= -60) { // mins
				$whole .= floor($diffsecs/-60).' min';
			} elseif($diffsecs <= 0) { // secs
				$whole .= round($diffsecs/-1).' sec';
			}
		}

		// Pluralize
		$whole .= (1 == abs(intval($whole))) ? '' : 's';

		if($diffsecs > 0 && !$is_delta)
			$whole .= ' ago';
		
		if($diffsecs == 0)
			$whole = 'just now';
		
		return $whole;
	}
	
	/**
	 * 
	 * @param string $string
	 * @param integer $precision
	 * @return string
	 * @test DevblocksPlatformTest
	 */
	static function strPrettyBytes($string, $precision='0') {
		if(!is_numeric($string))
			return '';
			
		$is_negative = (intval($string) < 0) ? true : false;
		$bytes = abs(intval($string));
		$precision = floatval($precision);
		$out = '';
		
		if($bytes >= 1000000000000) {
			$out = number_format($bytes/1000000000000,$precision) . ' TB';
		} elseif($bytes >= 1000000000) {
			$out = number_format($bytes/1000000000,$precision) . ' GB';
		} elseif ($bytes >= 1000000) {
			$out = number_format($bytes/1000000,$precision) . ' MB';
		} elseif ($bytes >= 1000) {
			$out = number_format($bytes/1000,$precision) . ' KB';
		} else {
			$out = $bytes . ' bytes';
		}
		
		return (($is_negative) ? '-' : '') . $out;
	}
	
	/**
	 * A big number the way a reader says it out loud: 200000 -> "200K", 1000000 -> "1M".
	 *
	 * @param string $string
	 * @param integer $precision
	 * @return string
	 * @test DevblocksPlatformTest
	 */
	static function strPrettyNumber($string, $precision='0') {
		if(!is_numeric($string))
			return '';
		
		$is_negative = (intval($string) < 0) ? true : false;
		$number = abs(intval($string));
		$precision = intval($precision);
		$out = '';
		
		// Truncate rather than round (the one place this parts ways with strPrettyBytes): a
		// 32,768-token context window is universally called "32K", never "33K". It also keeps
		// 999,999 from rounding up into a nonsensical "1000K". The round() guards binary
		// representation, where 2.9*10 is 28.999999999999996 and would floor a digit too far.
		$truncate = function($value) use ($precision) {
			$scale = pow(10, $precision);
			return number_format(floor(round($value * $scale, 6)) / $scale, $precision);
		};
		
		if($number >= 1000000000000) {
			$out = $truncate($number/1000000000000) . 'T';
		} elseif($number >= 1000000000) {
			$out = $truncate($number/1000000000) . 'B';
		} elseif($number >= 1000000) {
			$out = $truncate($number/1000000) . 'M';
		} elseif($number >= 1000) {
			$out = $truncate($number/1000) . 'K';
		} else {
			$out = strval($number);
		}
		
		return (($is_negative) ? '-' : '') . $out;
	}
	
	/**
	 * Takes a comma-separated value string and returns an array of tokens.
	 *
	 * @param string $string
	 * @param boolean $keep_blanks
	 * @param mixed $typecast
	 * @param boolean $limit
	 * @return array
	 * @test DevblocksPlatformTest
	 */
	static function parseCsvString($string, $keep_blanks=false, $typecast=null, $limit=null) {
		if(!is_string($string) || 0 == strlen($string))
			return [];
		
		if(!$keep_blanks)
			$string = rtrim($string, ', ');
		
		if($limit) {
			$tokens = explode(',', $string, $limit);
		} else {
			$tokens = explode(',', $string);
		}

		if(!is_array($tokens))
			return [];
		
		foreach($tokens as $k => $v) {
			if(!$keep_blanks && 0==strlen($tokens[$k])) {
				unset($tokens[$k]);
				continue;
			}
			
			if(!is_null($typecast)) {
				settype($v, $typecast);
			}
			
			$tokens[$k] = trim($v);
		}
		
		return $tokens;
	}
	
	static function strParseDecimal($number, $decimal_places=2, $decimal_separator='.') {
		if(!is_string($number) && !is_numeric($number))
			$number = '0';
		
		$is_negative = str_starts_with(trim($number), '-');
		$number = ltrim($number, '-+ ');
		
		if(0 == strlen($number))
			$number = '0';
		
		// Field params can hold anything; keep this to a sane number of places
		$decimal_places = DevblocksPlatform::intClamp(intval(is_numeric($decimal_places) ? $decimal_places : 0), 0, 64);
		
		if(!str_contains($decimal_separator, $number))
			$number .= $decimal_separator . str_repeat('0', $decimal_places);
		
		$parts = explode($decimal_separator, $number);
		
		$whole = DevblocksPlatform::strNum($parts[0]);
		$whole = str_pad($whole, 1, '0', STR_PAD_LEFT);
		
		$decimal = DevblocksPlatform::strNum($parts[1]);
		$decimal = str_pad($decimal, $decimal_places, '0', STR_PAD_RIGHT);
		
		// If the given number has too much precision, truncate it
		if(strlen($decimal) > $decimal_places)
			$decimal = substr($decimal, 0, $decimal_places);
		
		$number =  ($is_negative ? '-' : '') . $whole . $decimal;
		
		if(0 == $number)
			$number = '0';
		
		return $number;
	}
	
	static function strFormatDecimal($number, $decimal_places=2, $decimal_separator='.', $thousands_separator=',') {
		if(!is_string($number) && !is_numeric($number))
			$number = '0';
		
		$is_negative = str_starts_with(trim($number), '-');
		$number = ltrim($number, '-+ ');
		
		if(0 == strlen($number))
			$number = '0';
		
		// Field params can hold anything; keep this to a sane number of places
		$decimal_places = DevblocksPlatform::intClamp(intval(is_numeric($decimal_places) ? $decimal_places : 0), 0, 64);
		
		if($decimal_places) {
			$whole = substr($number, 0, -$decimal_places);
			$decimal = substr($number, -$decimal_places);
			$decimal = str_pad($decimal, $decimal_places, '0', STR_PAD_LEFT);
			
		} else {
			$whole = $number;
		}
		
		if(empty($whole))
			$whole = '0';
		
		if($thousands_separator && strlen($whole) > 3) {
			$whole_parts = preg_split('//', $whole, -1, PREG_SPLIT_NO_EMPTY);
			
			for($pos=count($whole_parts)-3; $pos > 0; $pos -= 3) {
				array_splice($whole_parts, $pos, 0, [$thousands_separator]);
			}
			
			$whole = implode('', $whole_parts);
		}
		
		if($decimal_places) {
			$number = $whole . $decimal_separator . $decimal;
		} else {
			$number = $whole;
		}
		
		return ($is_negative ? '-' : '') . $number;
	}
	
	/**
	 * 
	 * @param integer $number
	 * @param string $as
	 * @return string
	 * @test DevblocksPlatformTest
	 */
	static function formatNumberAs($number, $as) {
		$label = $number;
		
		switch($as) {
			case 'bytes':
				$label = DevblocksPlatform::strPrettyBytes(intval($number));
				break;
				
			case 'seconds':
				$label = DevblocksPlatform::strSecsToString(intval($number), 2);
				break;
				
			case 'minutes':
				$label = DevblocksPlatform::strSecsToString(intval($number) * 60);
				break;
				
			case 'number':
				$label = number_format(floatval($number), 0);
				break;
				
			case 'decimal':
				$label = number_format(floatval($number), 2);
				break;
			
			case 'percent':
				$label = number_format(floatval($number)) . '%';
				break;
			
			// [TODO] Currency
				
			default:
				break;
		}
		
		return $label;
	}
	
	/**
	 * Indents a flat JSON string or array to make it more human-readable.
	 *
	 * @param string|array $json The original JSON string to process.
	 * @return string Indented version of the original JSON string.
	 * @test DevblocksPlatformTest
	 */
	static function strFormatJson($json) {
		if(is_string($json))
			$json = json_decode($json, true);
		
		return self::jsonEncode($json);
	}
	
	static function jsonEncode(mixed $data) : string {
		return json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE | JSON_UNESCAPED_UNICODE);
	}
	
	/**
	 * Returns a pointer to an arbitrary property in a deeply nested JSON tree.  The pointer
	 * can be used to get or set the value at that location.
	 *
	 * @param array $array
	 * @param string $path
	 * @return mixed Pointer to the value at $path, or FALSE on error
	 * @test DevblocksPlatformTest
	 */
	static function &jsonGetPointerFromPath(array &$array, string $path) : mixed {
		$ptr = null;
		$array_keys = [];
		
		if(empty($path))
			return $ptr;
		
		$keys = explode('.', $path);
		
		if(!is_array($keys) || empty($keys))
			return $ptr;
		
		foreach($keys as $k) {
			$matches = [];
			
			if(preg_match('/(.*)\[(\d+)\]/', $k, $matches)) {
				$array_keys[] = $matches[1];
				$array_keys[] = $matches[2];
			} else {
				$array_keys[] = $k;
			}
		}

		$ptr =& $array;

		while(null !== ($key = array_shift($array_keys))) {
			if(!isset($ptr[$key])) {
				$ptr = null;
				return $ptr;
			}
			
			$ptr =& $ptr[$key];
		}

		return $ptr;
	}

	/**
	 * Clears any platform-level plugin caches.
	 *
	 */
	static function clearCache($one_cache=null) {
		$cache = DevblocksPlatform::services()->cache();

		if(!empty($one_cache)) {
			$cache->remove($one_cache);
			
		} else { // All
			$cache->remove(self::CACHE_ACL);
			$cache->remove(self::CACHE_ACTIVITY_POINTS);
			$cache->remove(self::CACHE_CONTEXTS);
			$cache->remove(self::CACHE_CONTEXTS_INSTANCES);
			$cache->remove(self::CACHE_CONTEXT_ALIASES);
			$cache->remove(self::CACHE_EVENTS);
			$cache->remove(self::CACHE_EVENT_POINTS);
			$cache->remove(self::CACHE_EXTENSIONS);
			$cache->remove(self::CACHE_PLUGINS);
			$cache->remove(self::CACHE_POINTS);
			$cache->remove(self::CACHE_STORAGE_PROFILES);
			$cache->remove(self::CACHE_TABLES);
			$cache->remove('devblocks:plugin:cerberusweb.core:params');
			$cache->remove('devblocks:plugin:devblocks.core:params');
			$cache->remove(_DevblocksClassLoadManager::CACHE_CLASS_MAP);
			$cache->removeByTags(['schema_mentions','schema_records','schema_workspaces','ui_search_menu','translations']);
			
			// Flush template cache
			if(!APP_SMARTY_COMPILE_PATH_MULTI_TENANT) {
				$tpl = DevblocksPlatform::services()->template();
				$tpl->clearCompiledTemplate();
			}
			
			if(!APP_SMARTY_SANDBOX_COMPILE_PATH_MULTI_TENANT) {
				$tpl = DevblocksPlatform::services()->templateSandbox();
				$tpl->clearCompiledTemplate();
			}
			
			// Clear all locale caches
			$langs = DAO_Translation::getDefinedLangCodes();
			if(is_array($langs) && !empty($langs))
			foreach(array_keys($langs) as $lang_code) {
				$cache->remove(self::CACHE_TAG_TRANSLATIONS . '_' . $lang_code);
			}
		}

		// Cache-specific 'after' actions
		switch($one_cache) {
			case self::CACHE_PLUGINS:
			case self::CACHE_EXTENSIONS:
			case NULL:
				self::getPluginRegistry();
				self::getExtensionRegistry();
				break;
		}
	}

	public static function registerClasses($file, $classes=[]) {
		$classloader = DevblocksPlatform::services()->classloader();
		$classloader->registerClasses($file, $classes);
	}
	
	public static function getRequestNonce() {
		if(is_array($_SESSION ?? null) && array_key_exists('nonce', $_SESSION))
			return $_SESSION['nonce'];
		
		return base64_encode(random_bytes(24));
	}
	
	public static function getStartTime() {
		return self::$start_time;
	}
	
	public static function getStartMemory() {
		return self::$start_memory;
	}
	
	public static function getStartPeakMemory() {
		return self::$start_peak_memory;
	}
	
	/**
	 * @return resource $fp
	 * @test DevblocksPlatformTest
	 */
	public static function getTempFile() {
		// Generate a new temporary file
		$file_name = tempnam(APP_TEMP_PATH, 'tmp');
		
		// Open the file pointer
		$fp = fopen($file_name, "w+b");
		
		// Manually keep track of these temporary files
		self::$_tmp_files[intval($fp)] = $file_name;
		return $fp;
	}
	
	/**
	 * @return string $filename
	 * @test DevblocksPlatformTest
	 */
	public static function getTempFileInfo($fp) {
		// If we're asking about a specific temporary file
		if(!empty($fp)) {
			if(@isset(self::$_tmp_files[intval($fp)]))
				return self::$_tmp_files[intval($fp)];
			return false;
		}
	}

	/**
	 * Checks whether the active database has any tables.
	 *
	 * @return boolean
	 */
	static function isDatabaseEmpty() {
		if(!(DevblocksPlatform::services()->database()))
			return true;
		
		$tables = self::getDatabaseTables();
		return empty($tables);
	}
	
	static function getDatabaseTables($nocache=false) {
		$cache = DevblocksPlatform::services()->cache();
		
		if($nocache || null === ($tables = $cache->load(self::CACHE_TABLES))) {
			// Make sure the database connection is valid or error out.
			if(!($db = DevblocksPlatform::services()->database()))
				return [];
			
			$tables = $db->metaTables();
			
			if(!$nocache && is_array($tables) && !empty($tables))
				$cache->save($tables, self::CACHE_TABLES);
		}
		
		return $tables;
	}

	/**
	 * Checks to see if the application needs to patch
	 *
	 * @return boolean
	 */
	static function versionConsistencyCheck() {
		if(!file_exists(APP_STORAGE_PATH . '/version.php'))
			return false;
			
		require_once(APP_STORAGE_PATH . '/version.php');
		
		if(defined('APP_BUILD_CACHED') && APP_BUILD_CACHED == APP_BUILD)
			return true;
		
		// If build changed, clear cache regardless of patch status
		$cache = DevblocksPlatform::services()->cache();
		$cache->clean();
		
		return false;
	}
	
	public static function logException(Throwable $e) {
		$orig_log_errors_max_len = ini_set('log_errors_max_len', 8192);
	
		error_log(sprintf("%s: %s [%s:%d]\n",
			get_class($e),
			$e->getMessage(),
			substr($e->getFile(), strlen(APP_PATH . DIRECTORY_SEPARATOR)),
			$e->getLine()
		));
		
		if($orig_log_errors_max_len)
			ini_set('log_errors_max_len', $orig_log_errors_max_len);
	}
	
	public static function logError($error_msg, $include_stacktrace=false, $allow_display=false) {
		if(extension_loaded('yaml')) {
            if(!is_string($error_msg) || !is_numeric($error_msg))
                $error_msg = yaml_emit($error_msg);
        }
		
		$orig_log_errors_max_len = ini_set('log_errors_max_len', 8192);
		
		error_log(rtrim($error_msg) . PHP_EOL);
		
		if($include_stacktrace) {
			error_log('Trace: ' . implode('; ', array_map(
				function($trace) {
					return sprintf("%s:%d (%s::%s)",
						substr($trace['file'] ?? null, strlen(APP_PATH)),
						$trace['line'] ?? -1,
						$trace['class'] ?? '',
						$trace['function'] ?? '',
					);
				},
				debug_backtrace()
			)) . PHP_EOL);
		}
		
		if($orig_log_errors_max_len)
			ini_set('log_errors_max_len', $orig_log_errors_max_len);
	}
	
	public static function noop() : void {
	}
	
	/**
	 *
	 * @return boolean
	 */
	static private function _needsToPatch() {
		$plugins = DevblocksPlatform::getPluginRegistry();
		
		// First install or upgrade
		if(empty($plugins))
			return true;

		foreach($plugins as $plugin) { /* @var $plugin DevblocksPluginManifest */
			if($plugin->enabled) {
				foreach($plugin->getPatches() as $patch) { /* @var $patch DevblocksPatch */
					if(!$patch->hasRun())
						return true;
				}
			}
		}
		
		return false;
	}
	
	/**
	 * Returns the list of extensions on a given extension point.
	 *
	 * @static
	 * @param string $point
	 * @return DevblocksExtensionManifest[]
	 */
	static function getExtensions($point, $as_instances=false, $sorted=true) {
		$results = [];
		$extensions = DevblocksPlatform::getExtensionRegistry();

		if(is_array($extensions))
		foreach($extensions as $extension) {
			if($extension->point == $point) {
				$results[$extension->id] = ($as_instances) ? $extension->createInstance() : $extension;
			}
		}
		
		if($sorted) {
			if($as_instances)
				DevblocksPlatform::sortObjects($results, 'manifest->name');
			else
				DevblocksPlatform::sortObjects($results, 'name');
		}
		
		return $results;
	}

	/**
	 * Returns the manifest of a given extension ID.
	 *
	 * @static
	 * @param string $extension_id
	 * @param boolean $as_instance
	 * @return DevblocksExtensionManifest
	 */
	static function getExtension($extension_id, $as_instance=false) {
		$extension_id = strval($extension_id);
		$extensions = DevblocksPlatform::getExtensionRegistry();
		
		if(!array_key_exists($extension_id, $extensions))
			return null;
		
		$extension = $extensions[$extension_id];
		
		if($as_instance)
			return $extension->createInstance();
		
		return $extension;
	}

	/**
	 * Returns an array of all contributed extension manifests.
	 *
	 * @static
	 * @return DevblocksExtensionManifest[]
	 */
	static function getExtensionRegistry($nocache=false, $with_disabled=false) {
		$cache = DevblocksPlatform::services()->cache();
		
		// Forced
		if($with_disabled)
			$nocache = true;
		
		// Retrieve and cache
		if($nocache || null === ($extensions = $cache->load(self::CACHE_EXTENSIONS))) {
			$db = DevblocksPlatform::services()->database();
			if(is_null($db))
				return;
			
			$extensions = [];
			
			$sql = sprintf("SELECT e.id , e.plugin_id, e.point, e.pos, e.name , e.file , e.class, e.params ".
				"FROM cerb_extension e ".
				"INNER JOIN cerb_plugin p ON (e.plugin_id=p.id) ".
				"WHERE 1 ".
				"%s ".
				"ORDER BY e.plugin_id ASC, e.pos ASC",
					($with_disabled ? '' : 'AND p.enabled = 1')
				);
			
			if(!($results = $db->GetArrayMaster($sql)))
				return false;
				
			foreach($results as $row) {
				$extension = new DevblocksExtensionManifest();
				$extension->id = $row['id'];
				$extension->plugin_id = $row['plugin_id'];
				$extension->point = $row['point'];
				$extension->name = $row['name'];
				$extension->file = $row['file'];
				$extension->class = $row['class'];
				$extension->params = json_decode($row['params'] ?: '[]', true) ?: [];
				
				if(empty($extension->params))
					$extension->params = [];
				$extensions[$extension->id] = $extension;
			}

			if(!$nocache)
				$cache->save($extensions, self::CACHE_EXTENSIONS);
		}
		
		return $extensions;
	}
	
	static function getExtensionPoints() {
		$extension_point_meta = [
			'cerb.automation.trigger' => [
				'id' => 'cerb.automation.trigger',
				'label' => 'Automation Trigger',
				'class' => 'Extension_AutomationTrigger',
				'examples' => [],
				'extensible' => true,
			],
			'cerb.resource.type' => [
				'id' => 'cerb.resource.type',
				'label' => 'Resource Type',
				'class' => 'Extension_ResourceType',
				'examples' => [],
				'extensible' => true,
			],
			'cerb.card.widget' => [
				'label' => 'Card Widget',
				'class' => 'Extension_CardWidget',
				'examples' => [],
				'extensible' => true,
			],
			'cerb.custom_field' => [
				'label' => 'Custom Field Type',
				'class' => 'Extension_CustomField',
				'examples' => [],
				'extensible' => true,
			],
			'cerb.portal' => [
				'label' => 'Portal',
				'class' => 'Extension_CommunityPortal',
				'examples' => [],
				'extensible' => true,
			],
			'cerb.portal.layout.widget' => [
				'label' => 'Portal Layout Widget',
				'class' => 'Extension_PortalLayoutWidget',
				'examples' => [],
				'extensible' => true,
			],
			'cerb.portal.page' => [
				'label' => 'Portal Page',
				'class' => 'Extension_PortalPage',
				'examples' => [],
				'extensible' => true,
			],
			'cerb.portal.widget' => [
				'label' => 'Portal Widget',
				'class' => 'Extension_PortalWidget',
				'examples' => [],
				'extensible' => true,
			],
			'cerb.profile.tab' => [
				'label' => 'Profile Tab Type',
				'class' => 'Extension_ProfileTab',
				'examples' => [],
				'extensible' => true,
			],
			'cerb.profile.tab.widget' => [
				'label' => 'Profile Widget Type',
				'class' => 'Extension_ProfileWidget',
				'examples' => [],
				'extensible' => true,
			],
			'cerb.connected_service.provider' => [
				'label' => 'Connected Service Provider',
				'class' => 'Extension_ConnectedServiceProvider',
				'examples' => [],
				'extensible' => true,
			],
			'cerberusweb.calendar.datasource' => [
				'label' => 'Calendar Datasource',
				'class' => 'Extension_CalendarDatasource',
				'examples' => [],
			],
			'cerberusweb.cron' => [
				'label' => 'Scheduled Job',
				'class' => 'CerberusCronPageExtension',
				'examples' => [],
			],
			'cerberusweb.datacenter.sensor' => [
				'label' => 'Sensor Type',
				'class' => 'Extension_Sensor',
				'examples' => [],
			],
			'cerberusweb.mail.transport' => [
				'label' => 'Mail Transport Type',
				'class' => 'Extension_MailTransport',
				'examples' => [],
				'extensible' => true,
			],
			'cerberusweb.page' => [
				'label' => 'Page Type',
				'class' => 'CerberusPageExtension',
				'examples' => [],
			],
			'cerberusweb.renderer.prebody' => [
				'label' => 'Prebody Renderer',
				'class' => 'Extension_AppPreBodyRenderer',
				'examples' => [],
			],
			'cerberusweb.rest.controller' => [
				'label' => 'Rest API Controller',
				'class' => 'Extension_RestController',
				'examples' => [],
			],
			'cerberusweb.ui.page.menu.item' => [
				'label' => 'Page Menu Item',
				'class' => 'Extension_PageMenuItem',
				'examples' => [],
			],
			'cerberusweb.ui.page.section' => [
				'label' => 'Page Section',
				'class' => 'Extension_PageSection',
				'examples' => [],
			],
			'cerberusweb.ui.workspace.page' => [
				'label' => 'Workspace Page Type',
				'class' => 'Extension_WorkspacePage',
				'examples' => [],
				'extensible' => true,
			],
			'cerberusweb.ui.workspace.tab' => [
				'label' => 'Workspace Tab Type',
				'class' => 'Extension_WorkspaceTab',
				'examples' => [],
				'extensible' => true,
			],
			'cerberusweb.ui.workspace.widget' => [
				'label' => 'Workspace Widget Type',
				'class' => 'Extension_WorkspaceWidget',
				'examples' => [],
				'extensible' => true,
			],
			'cerberusweb.ui.workspace.widget.datasource' => [
				'label' => 'Workspace Widget Datasource',
				'class' => 'Extension_WorkspaceWidgetDatasource',
				'examples' => [],
				'extensible' => true,
			],
			'devblocks.cache.engine' => [
				'label' => 'Cache Engine',
				'class' => 'Extension_DevblocksCacheEngine',
				'examples' => [],
				'extensible' => true,
			],
			'devblocks.context' => [
				'label' => 'Record Type',
				'class' => 'Extension_DevblocksContext',
				'examples' => [],
			],
			'devblocks.controller' => [
				'label' => 'Controller',
				'class' => 'DevblocksControllerExtension',
				'examples' => [],
			],
			'devblocks.listener.event' => [
				'label' => 'Event Listener',
				'class' => 'DevblocksEventListenerExtension',
				'examples' => [],
			],
			'devblocks.listener.http' => [
				'label' => 'Http Request Listener',
				'class' => 'DevblocksHttpResponseListenerExtension',
				'examples' => [],
			],
			'devblocks.storage.engine' => [
				'label' => 'Storage Engine',
				'class' => 'Extension_DevblocksStorageEngine',
				'examples' => [],
			],
			'devblocks.storage.schema' => [
				'label' => 'Storage Schema',
				'class' => 'Extension_DevblocksStorageSchema',
				'examples' => [],
			],
			'usermeet.login.authenticator' => [
				'label' => 'Support Center Login Authenticator',
				'class' => 'Extension_ScLoginAuthenticator',
				'examples' => [],
			],
			'usermeet.sc.controller' => [
				'label' => 'Support Center Controller',
				'class' => 'Extension_UmScController',
				'examples' => [],
			],
			'usermeet.sc.rss.controller' => [
				'label' => 'Support Center RSS Feed',
				'class' => 'Extension_UmScRssController',
				'examples' => [],
			],
		];
		
		if(DevblocksPlatform::isPluginEnabled('cerb.behaviors.legacy')) {
			$extension_point_meta['devblocks.event'] = [
				'label' => 'Bot Event',
				'class' => 'Extension_DevblocksEvent',
				'examples' => [],
			];
			
			$extension_point_meta['devblocks.event.action'] = [
				'label' => 'Bot Action',
				'class' => 'Extension_DevblocksEventAction',
				'examples' => [],
			];
		}
		
		DevblocksPlatform::sortObjects($extension_point_meta, '[label]');
		
		return $extension_point_meta;
	}	

	/**
	 * Every extension point this installation actually has, merged with whatever getExtensionPoints()
	 * documents about it.
	 *
	 * getExtensionPoints() is a hand-maintained array and real points go missing from it -- as of 12.0 it
	 * doesn't know cerb.automation.api_command, cerb.automation.template, cerb.queue.consumer,
	 * cerb.search.index, or cerb.toolbar. Anything that VALIDATES a caller's point against that array
	 * therefore rejects points that plainly exist. Deriving the set from the extension registry can't fall
	 * behind the app; the curated array still supplies the human label and the base class, and its own
	 * points are kept even with nothing registered on them, because an empty point is exactly what a plugin
	 * author is looking for.
	 *
	 * Counts and membership follow getExtensionRegistry(), which joins on enabled plugins -- so a disabled
	 * plugin's extensions are absent here for the same reason they're unreachable everywhere else.
	 *
	 * Sorted by id, which is what a caller types. Use getExtensionPoints() when you specifically want the
	 * documented set (the plugin-docs generator does).
	 *
	 * @return array [point => ['id'=>string, 'label'=>string, 'class'=>string, 'extensions'=>int]]
	 */
	static function getExtensionPointRegistry() {
		$meta = DevblocksPlatform::getExtensionPoints() ?: [];
		$counts = [];
		
		foreach(DevblocksPlatform::getExtensionRegistry() ?: [] as $extension) { /* @var $extension DevblocksExtensionManifest */
			$point = strval($extension->point);
			
			if('' === $point)
				continue;
			
			$counts[$point] = ($counts[$point] ?? 0) + 1;
		}
		
		$points = [];
		
		foreach(array_unique(array_merge(array_keys($counts), array_keys($meta))) as $point) {
			$points[$point] = [
				'id' => $point,
				'label' => strval($meta[$point]['label'] ?? ''),
				'class' => strval($meta[$point]['class'] ?? ''),
				'extensions' => intval($counts[$point] ?? 0),
			];
		}
		
		ksort($points);
		
		return $points;
	}

	static function getActivityPointRegistry() {
		$cache = DevblocksPlatform::services()->cache();
		$plugins = DevblocksPlatform::getPluginRegistry();
		
		if(empty($plugins))
			return [];
			
		if(null !== ($activities = $cache->load(self::CACHE_ACTIVITY_POINTS)))
			return $activities;
			
		$activities = [];
			
		foreach($plugins as $plugin) { /* @var $plugin DevblocksPluginManifest */
			if($plugin->enabled)
			foreach($plugin->getActivityPoints() as $point => $data) {
				$activities[$point] = $data;
			}
		}

		// Merge in custom activities from workflows
		
		if(class_exists('DAO_Workflow')) {
			$workflows = DAO_Workflow::getWithExtensions(Model_Workflow::HAS_ACTIVITIES);
		} else {
			$workflows = [];
		}
		
		foreach($workflows as $workflow) {
			if(!$workflow_kata = $workflow->getParsedTemplate())
				continue;
			
			if(!($workflow_kata['extensions'] ?? []))
				continue;
			
			foreach($workflow_kata['extensions'] as $extension_key => $extension) {
				$type = DevblocksPlatform::services()->string()->strBefore($extension_key, '/');
				
				if(
					$type != 'activity'
					|| !($extension['id'] ?? null)
					|| !($extension['label'] ?? null)
					|| !($extension['message'] ?? null)
				) continue;
				
				$activities[$extension['id']] = [
					'point' => $extension['id'],
					'params' => [
						'label_key' => $extension['label'],
						'string_key' => $extension['message'],
						'options' => null,
					]
				];
			}
		}
		
		DevblocksPlatform::sortObjects($activities, '[params]->[label_key]');
		
		$cache->save($activities, self::CACHE_ACTIVITY_POINTS);
		return $activities;
	}
	
	/**
	 * @return DevblocksEventPoint[]
	 */
	static function getEventPointRegistry() {
		$cache = DevblocksPlatform::services()->cache();
		if(null !== ($events = $cache->load(self::CACHE_EVENT_POINTS)))
			return $events;

		$events = array();
		$plugins = self::getPluginRegistry();
		
		// [JAS]: Event point hashing/caching
		if(is_array($plugins))
		foreach($plugins as $plugin) { /* @var $plugin DevblocksPluginManifest */
			$events = array_merge($events,$plugin->event_points);
		}
		
		if(!empty($events))
			$cache->save($events, self::CACHE_EVENT_POINTS);
		
		return $events;
	}
	
	/**
	 * @return DevblocksAclPrivilege[]
	 */
	static function getAclRegistry() {
		$cache = DevblocksPlatform::services()->cache();
		$plugins = DevblocksPlatform::getPluginRegistry();
		
		if(null !== ($acl = $cache->load(self::CACHE_ACL)))
			return $acl;
		
		$acl = [];
		
		foreach($plugins as $plugin) { /* @var $plugin DevblocksPluginManifest */
			if($plugin->enabled) {
				foreach ($plugin->getPermissions() as $point => $data) {
					$priv = new DevblocksAclPrivilege();
					$priv->id = $point;
					$priv->plugin_id = $plugin->id;
					$priv->label = $data['label'] ?? $point;
					$acl[$point] = $priv;
				}
			}
		}
		
		// Merge in custom permissions from workflows
		
		if(class_exists('DAO_Workflow')) {
			$workflows = DAO_Workflow::getWithExtensions(Model_Workflow::HAS_PERMISSIONS);
		} else {
			$workflows = [];
		}
		
		foreach($workflows as $workflow) {
			if(!$workflow_kata = $workflow->getParsedTemplate())
				continue;
			
			if(!($workflow_kata['extensions'] ?? []))
				continue;
			
			foreach($workflow_kata['extensions'] as $extension_key => $extension) {
				$type = DevblocksPlatform::services()->string()->strBefore($extension_key, '/');
				
				if(
					$type != 'permission'
					|| !($extension['id'] ?? null)
					|| !($extension['label'] ?? null)
				) continue;
				
				if(!str_starts_with($extension['label'], '['))
					$extension['label'] = '[' . $workflow->name . '] ' . $extension['label'];
				
				$priv = new DevblocksAclPrivilege();
				$priv->id = $extension['id'];
				$priv->label = $extension['label'];
				$priv->plugin_id = 'cerberusweb.core';
				$acl[$extension['id']] = $priv;
			}
		}
		
		$cache->save($acl, self::CACHE_ACL);
		return $acl;
	}
	
	static function getEventRegistry() {
		$cache = DevblocksPlatform::services()->cache();
		if(null !== ($events = $cache->load(self::CACHE_EVENTS)))
			return $events;
		
		$extensions = self::getExtensions('devblocks.listener.event',false);
		$events = array('*');
		
		// [JAS]: Event point hashing/caching
		if(is_array($extensions))
		foreach($extensions as $extension) { /* @var $extension DevblocksExtensionManifest */
			$evts = $extension->params['events'][0] ?? null;
			
			// Global listeners (every point)
			if(empty($evts) && !is_array($evts)) {
				$events['*'][] = $extension->id;
				continue;
			}
			
			if(is_array($evts))
			foreach(array_keys($evts) as $evt) {
				$events[$evt][] = $extension->id;
			}
		}
		
		if(is_array($events) && !empty($events))
			$cache->save($events, self::CACHE_EVENTS);
		
		return $events;
	}
	
	/**
	 * Returns an array of all contributed plugin manifests.
	 *
	 * @static
	 * @return DevblocksPluginManifest[]
	 */
	static function getPluginRegistry() {
		$cache = DevblocksPlatform::services()->cache();
		
		if(null !== ($plugins = $cache->load(self::CACHE_PLUGINS)))
			return $plugins;
		
		if(!($db = DevblocksPlatform::services()->database()) || DevblocksPlatform::isDatabaseEmpty())
			return;
			
		$plugins = [];
			
		$sql = "SELECT p.* ".
			"FROM cerb_plugin p ".
			"ORDER BY p.enabled DESC, p.name ASC "
			;
		$results = $db->GetArrayMaster($sql);

		foreach($results as $row) {
			$plugin = new DevblocksPluginManifest();
			$plugin->id = $row['id'] ?? null;
			$plugin->enabled = intval($row['enabled'] ?? null);
			$plugin->name = $row['name'] ?? null;
			$plugin->description = $row['description'] ?? null;
			$plugin->author = $row['author'] ?? null;
			$plugin->version = intval($row['version'] ?? null);
			$plugin->link = $row['link'] ?? null;
			$plugin->dir = $row['dir'] ?? null;

			// JSON decode
			if(isset($row['manifest_cache_json'])
				&& null != ($manifest_cache_json = $row['manifest_cache_json'])) {
				$plugin->manifest_cache = json_decode($manifest_cache_json, true);
			}

			if(file_exists($plugin->getStoragePath() . '/' . 'plugin.xml'))
				$plugins[$plugin->id] = $plugin;
		}

		$sql = "SELECT p.id, p.name, p.params, p.plugin_id ".
			"FROM cerb_event_point p "
			;
		$results = $db->GetArrayMaster($sql);

		foreach($results as $row) {
			$point = new DevblocksEventPoint();
			$point->id = $row['id'];
			$point->name = $row['name'];
			$point->plugin_id = $row['plugin_id'];
			
			$params = $row['params'];
			$point->params = json_decode($params ?: '[]', true) ?: [];

			if(isset($plugins[$point->plugin_id])) {
				$plugins[$point->plugin_id]->event_points[$point->id] = $point;
			}
		}
		
		self::_sortPluginsByDependency($plugins);
		
		if(is_array($plugins) && !empty($plugins))
			$cache->save($plugins, self::CACHE_PLUGINS);
		
		return $plugins;
	}
	
	static public function isPluginEnabled($plugin_id) {
		if(null != ($plugin = self::getPlugin($plugin_id))) {
			return $plugin->enabled;
		};
		return false;
	}
	
	static private function _sortPluginsByDependency(&$plugins) {
		$dependencies = array();
		$seen = array();
		$order = array();
		
		// Dependencies
		foreach($plugins as $plugin) {
			$deps = $plugin->manifest_cache['dependencies'] ?? null;
			$dependencies[$plugin->id] = is_array($deps) ? $deps : array();
		}
		
		if(is_array($plugins))
		foreach($plugins as $plugin)
			self::_recursiveDependency($plugin->id, $dependencies, $seen, $order);

		$original = $plugins;
		$plugins = array();
			
		if(is_array($order))
		foreach($order as $order_id) {
			if(!isset($original[$order_id]))
				continue;
			
			$plugins[$order_id] = $original[$order_id];
		}
	}

	static private function _recursiveDependency($id, $deps, &$seen, &$order, $level=0) {
		if(isset($seen[$id]))
			return true;
	
		if(isset($deps[$id]) && !empty($deps[$id])) {
			foreach($deps[$id] as $dep) {
				if(!self::_recursiveDependency($dep, $deps, $seen, $order, ++$level))
					return false;
			}
		}
		
		if(!isset($seen[$id])) {
			$order[] = $id;
			$seen[$id] = true;
		}
		
		return true;
	}
	
	/**
	 *
	 * @param string $id
	 * @return DevblocksPluginManifest
	 */
	static function getPlugin($id) {
		$plugins = DevblocksPlatform::getPluginRegistry();

		if(isset($plugins[$id]))
			return $plugins[$id];
		
		return null;
	}

	/**
	 * Reads and caches manifests from the features + plugins directories.
	 *
	 * @static
	 * @return DevblocksPluginManifest[]
	 */
	static function readPlugins($is_update=true, array $only_scan_dirs = []) {
		$plugins = [];
		
		$scan_dirs = ['features','plugins','storage/plugins'];
		
		if($only_scan_dirs)
			$scan_dirs = array_values(array_intersect($scan_dirs, $only_scan_dirs));
		
		// Devblocks
		if(null !== ($manifest = self::_readPluginManifest(DEVBLOCKS_PATH, $is_update)))
			$plugins[] = $manifest;
		
		// Application
		if(is_array($scan_dirs))
		foreach($scan_dirs as $scan_dir) {
			switch($scan_dir) {
				case 'features':
					$scan_path = APP_PATH . '/features';
					break;
					
				case 'plugins':
					$scan_path = APP_PATH . '/plugins';
					break;
					
				case 'storage/plugins':
					$scan_path = APP_STORAGE_PATH . '/plugins';
					break;
					
				default:
					continue 2;
			}
			
			if(is_dir($scan_path)) {
				if($dh = opendir($scan_path)) {
					while (($file = readdir($dh)) !== false) {
						if($file=="." || $file == "..")
							continue;
							
						$plugin_path = $scan_path . '/' . $file;
						
						if(is_dir($plugin_path) && file_exists($plugin_path . '/plugin.xml')) {
							$manifest = self::_readPluginManifest($plugin_path, $is_update); /* @var $manifest DevblocksPluginManifest */
							
							if(null != $manifest) {
								$plugins[$manifest->id] = $manifest;
							}
						}
					}
					closedir($dh);
				}
			}
		}
		
		DevblocksPlatform::clearCache(DevblocksPlatform::CACHE_PLUGINS);
		DevblocksPlatform::services()->classloader()->destroy();
		
		return $plugins;
	}

	/**
	 * @return _DevblocksServices
	 */
	static function services() {
		return _DevblocksServices::getInstance();
	}
	
	static function getPluginSetting($plugin_id, $key, $default=null, $json_decode=false, $encrypted=false) {
		$settings = DevblocksPlatform::services()->pluginSettings();
		return $settings->get($plugin_id, $key, $default, $json_decode, $encrypted);
	}
	
	static function setPluginSetting($plugin_id, $key, $value, $json_encode=false, $encrypted=false) {
		$settings = DevblocksPlatform::services()->pluginSettings();
		return $settings->set($plugin_id, $key, $value, $json_encode, $encrypted);
	}
	
	static function setRegistryKey($key, $value, $as=DevblocksRegistryEntry::TYPE_STRING, $persist=false, $expires_at=0) {
		$registry = DevblocksPlatform::services()->registry();
		$registry->set($key, $value, $as);
		$registry->persist($key, $persist, $expires_at);
	}
	
	static function getRegistryKey($key, $as=DevblocksRegistryEntry::TYPE_STRING, $default=null) {
		$registry = DevblocksPlatform::services()->registry();
		
		if(is_null($value = $registry->get($key, $as, $default)))
			return null;
		
		return $value;
	}
	
	static private function _deepCloneArray(&$array) {
		if(is_array($array))
		foreach($array as &$element) {
			// Recurse if needed
			if(is_array($element)) {
				self::_deepCloneArray($element);
				
			} else if(is_object($element)) {
				$element = clone $element;
			}
		}
		unset($element);
	}

	static function deepCloneArray($array) {
		$copy = $array;
		self::_deepCloneArray($copy);
		return $copy;
	}
	
	static function extractArrayValues($array, $key, $only_unique=true, array $ignore=[]) {
		if(empty($key) || !is_array($array))
			return array();
		
		// Convert any nested objects to arrays
		foreach($array as $k => $v) {
			if(is_object($v))
				$array[$k] = json_decode(json_encode($v), true);
		}
		
		$results = [];
		
		array_walk_recursive($array, function($v, $k) use ($key, &$results) {
			if(0 == strcasecmp($key, $k))
				$results[] = $v;
		});
		
		if($only_unique)
			$results = array_unique($results);
		
		if($ignore)
			$results = array_diff($results, $ignore);
		
		return array_values($results);
	}
	
	/**
	 * 
	 * @param array $array
	 * @param string $type
	 * @param array $options
	 * @return mixed
	 * @test DevblocksPlatformTest
	 */
	static function sanitizeArray($array, string $type, array $options=[]) {
		if(!is_array($array))
			return [];
		
		switch($type) {
			case 'bit':
				return _DevblocksSanitizationManager::arrayAs($array, 'bit');
				
			case 'bool':
			case 'boolean':
				return _DevblocksSanitizationManager::arrayAs($array, 'boolean');
				
			case 'decimal':
			case 'float':
				return _DevblocksSanitizationManager::arrayAs($array, 'float');
				
			case 'int':
			case 'integer':
				$array = _DevblocksSanitizationManager::arrayAs($array, 'integer');
				
				if(is_array($options) && in_array('nonzero', $options)) {
					foreach($array as $k => $v) {
						if(empty($v))
							unset($array[$k]);
					}
				}
				
				if(in_array('unique', $options)) {
					$array = array_unique($array);
				}
				
				return $array;
				
			case 'str':
			case 'string':
				return _DevblocksSanitizationManager::arrayAs($array, 'string');
				
			default:
				break;
		}
		
		return false;
	}
	
	/**
	 * 
	 * @param array $array
	 * @param string $on
	 * @param boolean $ascending
	 * @test DevblocksPlatformTest
	 */
	static function sortObjects(&$array, $on, $ascending=true) {
		_DevblocksSortHelper::sortObjects($array, $on, $ascending);
	}
	
	/**
	 * @param $profile_id | $extension_id, $options
	 * @return Extension_DevblocksStorageEngine|false
	 */
	static function getStorageService() {
		$args = func_get_args();

		if(empty($args))
			return false;
		
		$profile = $args[0];
		$params = [];
		
		// Handle $profile polymorphism
		if($profile instanceof Model_DevblocksStorageProfile) {
			$extension = $profile->extension_id;
			$params['_profile_id'] = $profile->id;
			
			if(is_array($profile->params))
				$params = array_merge($params, $profile->params);
			
		} else if(is_numeric($profile)) {
			$storage_profile = DAO_DevblocksStorageProfile::get($profile);
			$extension = $storage_profile->extension_id;
			$params['_profile_id'] = $storage_profile->id;
			
			if(is_array($storage_profile->params))
				$params = array_merge($params, $storage_profile->params);
			
		} else if(is_string($profile)) {
			$extension = $profile;
			$params['_profile_id'] = 0;
			
			if(isset($args[1]) && is_array($args[1]))
				$params = array_merge($params, $args[1]);
			
		} else {
			return false;
		}
		
		return _DevblocksStorageManager::getEngine($extension, $params);
	}

	private static function _discoverTimezone() {
		$timezone = null;
		
		// Try worker session
		if(empty($timezone) && isset($_SESSION['timezone']))
			$timezone = $_SESSION['timezone'];
		
		// Try app default
		if(empty($timezone))
			$timezone = DevblocksPlatform::getPluginSetting('cerberusweb.core', CerberusSettings::TIMEZONE, null);
		
		// Try system timezone
		if(empty($timezone))
			@$timezone = date_default_timezone_get();
		
		// Otherwise, use UTC
		if(empty($timezone))
			$timezone = 'UTC';
		
		return $timezone;
	}

	static function getTimezone() {
		if(!empty(self::$timezone))
			return self::$timezone;
		
		return @date_default_timezone_get();
	}
	
	static function setTimezone($timezone=null) {
		if(empty($timezone))
			$timezone = self::_discoverTimezone();
		
		self::$timezone = $timezone;
		@date_default_timezone_set(self::$timezone);
		return self::$timezone;
	}
	
	/**
	 * 
	 * @param string $locale
	 * @test DevblocksPlatformTest
	 */
	static function setLocale($locale) {
		@setlocale(LC_ALL, $locale);
		self::$locale = $locale;
	}
	
	/**
	 * @test DevblocksPlatformTest
	 */
	static function getLocale() {
		if(!empty(self::$locale))
			return self::$locale;
			
		return 'en_US';
	}
	
	/**
	 * @return string
	 * @test DevblocksPlatformTest
	 */
	static function getDateTimeFormat() {
		return self::$dateTimeFormat;
	}
	
	/**
	 * 
	 * @param string $time_format
	 * @test DevblocksPlatformTest
	 */
	static function setDateTimeFormat($time_format) {
		self::$dateTimeFormat = $time_format;
	}
	
	/**
	 * @return _DevblocksTranslationManager
	 */
	static function getTranslationService() {
		static $languages = [];
		$locale = DevblocksPlatform::getLocale();

		// Registry
		if(array_key_exists($locale, $languages))
			return $languages[$locale];

		$cache = DevblocksPlatform::services()->cache();
		
		if(null === ($map = $cache->load(self::CACHE_TAG_TRANSLATIONS.'_'.$locale))) { /* @var $cache _DevblocksCacheManager */
			$map = [];
			$map_en = DAO_Translation::getMapByLang('en_US');
			if(0 != strcasecmp('en_US', $locale))
				$map_loc = DAO_Translation::getMapByLang($locale);
			
			// Merge in workflow translations
			if(class_exists('DAO_Workflow')) {
				$workflows = DAO_Workflow::getWithExtensions(Model_Workflow::HAS_TRANSLATIONS);
			} else {
				$workflows = [];
			}
			
			foreach($workflows as $workflow) {
				if(!($workflow_kata = $workflow->getParsedTemplate()))
					continue;
				
				foreach(($workflow_kata['extensions'] ?? []) as $extension_key => $extension_data) {
					$extension_data['langs'] = $extension_data['langs'] ?? [];
					
					if(str_starts_with($extension_key, 'translation')) {
						if($extension_data['langs']['en_US'] ?? null) {
							$string = new Model_Translation();
							$string->id = 0;
							$string->string_id = $extension_data['id'];
							$string->lang_code = 'en_US';
							$string->string_default = $extension_data['langs']['en_US'];
							$map_en[$extension_data['id']] = $string;
						} else if (array_key_exists($locale, $extension_data['langs'])) {
							$string = new Model_Translation();
							$string->id = 0;
							$string->string_id = $extension_data['id'];
							$string->lang_code = $locale;
							$string->string_default = $extension_data['langs'][$locale];
							$map_loc[$extension_data['id']] = $string;
						}
					}
				}
			}
			
			// Loop through the English string objects
			if(is_array($map_en))
			foreach($map_en as $string_id => $obj_string_en) {
				$string = '';
				
				// If we have a locale to check
				if(isset($map_loc) && is_array($map_loc)) {
					@$obj_string_loc = $map_loc[$string_id];
					@$string =
						(!empty($obj_string_loc->string_override))
						? $obj_string_loc->string_override
						: $obj_string_loc->string_default;
				}
				
				// If we didn't hit, load the English default
				if(empty($string))
				@$string =
					(!empty($obj_string_en->string_override))
					? $obj_string_en->string_override
					: $obj_string_en->string_default;
					
				// If we found any match
				if(!empty($string))
					$map[$string_id] = $string;
			}
			unset($obj_string_en);
			unset($obj_string_loc);
			unset($map_en);
			unset($map_loc);
			
			// Cache with tag (tag allows easy clean for multiple langs at once)
			if(is_array($map) && !empty($map))
				$cache->save($map,self::CACHE_TAG_TRANSLATIONS.'_'.$locale, ['translations']);
		}
		
		$translate = _DevblocksTranslationManager::getInstance();
		$translate->addLocale($locale, $map);
		$translate->setLocale($locale);
		
		$languages[$locale] = $translate;

		return $translate;
	}

	/**
	 *
	 * @return DevblocksHttpRequest
	 */
	static function getHttpRequest() {
		return self::$request;
	}

	/**
	 * @param DevblocksHttpRequest $request
	 */
	static function setHttpRequest(DevblocksHttpRequest $request) {
		self::$request = $request;
	}

	/**
	 *
	 * @return DevblocksHttpRequest
	 */
	static function getHttpResponse() {
		return self::$response;
	}

	/**
	 * @param DevblocksHttpResponse $response
	 */
	static function setHttpResponse(DevblocksHttpResponse $response) {
		self::$response = $response;
	}
	
	static function getHttpHeaders() {
		$headers = [];
		
		foreach($_SERVER as $k => $v) {
			if(str_starts_with($k, 'HTTP_')) {
				$headers[DevblocksPlatform::strLower(substr($k, 5))] = $v;
			}
		}
		
		return $headers;
	}
	
	static function getHttpMethod() {
		return DevblocksPlatform::strUpper($_SERVER['REQUEST_METHOD'] ?? '');
	}
	
	static function getHttpParams() {
		$params = [];
		
		foreach($_GET as $k => $v) {
			$params[DevblocksPlatform::strLower(DevblocksPlatform::strAlphaNum(str_replace('-', '_', $k), '_', ''))] = $v;
		}
		foreach($_POST as $k => $v) {
			$params[DevblocksPlatform::strLower(DevblocksPlatform::strAlphaNum(str_replace('-', '_', $k), '_', ''))] = $v;
		}
		
		return $params;
	}
	
	static function getHttpBody() {
		$contents = "";
		
		$body_data = fopen("php://input" , "rb");
		while(!feof($body_data))
			$contents .= fread($body_data, 4096);
		fclose($body_data);
		
		return $contents;
	}
	
	static function isStateless() {
		return self::$is_stateless;
	}
	
	static function setStateless($bool) {
		self::$is_stateless = $bool;
	}
	
	static function getLastError() {
		return self::$_error_last;
	}
	
	static function errorHandler(int $errno=0, ?string $errstr=null, ?string $errfile=null, ?int $errline=null) : bool {
		static $seen = [];
		
		// Suppress if we're not reporting at this level in production
		if(!DEVELOPMENT_MODE && 0 == (error_reporting() & $errno)) {
			return true;
		}
		
		// Suppress deprecation warnings in production
		if(
			!DEVELOPMENT_MODE
			&& (0 == ((E_ALL & ~E_DEPRECATED) & $errno)) 
		) {
			return true;
		}
		
		// Temporarily ignore Smarty errors in production
		if(
			!DEVELOPMENT_MODE
			&& false !== stristr($errfile, '/templates_c/')
			&& (0 == ((E_ALL & ~E_DEPRECATED & ~E_WARNING & ~E_NOTICE) & $errno))
			) {
			return true;
		}
		
		// Ignore warnings/notices from dependencies in production
		if(
			!DEVELOPMENT_MODE 
			&& false !== stristr($errfile, '/vendor/')
			&& (0 == ((E_ALL & ~E_DEPRECATED & ~E_WARNING & ~E_NOTICE) & $errno))
			) {
			return true;
		}
		
		if(
			!DEVELOPMENT_MODE
			&& E_WARNING == $errno
			&& $errstr == 'yaml_emit(): Invalid UTF-8 sequence in argument'
		) {
			return true;
		}
		
		// Suppress repeated errors this request
		
		$seen_key = $errfile . ':' . $errline;
		
		if($seen[$seen_key] ?? null)
			return true;
		
		$seen[$seen_key] = true;
		
		// Store the last error
		
		self::$_error_last = [
			'type' => $errno,
			'message' => $errstr,
			'file' => $errfile,
			'line' => $errline
		];
		
		error_log(sprintf("[%d] %s %s %d (%d)\n", $errno, $errstr, $errfile, $errline, error_reporting()));
		
		return true;
	}

	/**
	 * Initializes the plugin platform (paths, etc).
	 *
	 * @static
	 * @return void
	 */
	static function init() {
		self::$start_time = microtime(true);
		if(function_exists('memory_get_usage') && function_exists('memory_get_peak_usage')) {
			self::$start_memory = memory_get_usage();
			self::$start_peak_memory = memory_get_peak_usage();
		}

		set_error_handler(['DevblocksPlatform','errorHandler']);	

		// Security
		
		if(php_sapi_name() != 'cli' && !headers_sent()) {
			// Counter MIME-based attacks
			DevblocksPlatform::services()->http()->setHeader('X-Content-Type-Options', 'nosniff');
			
			// X-Frame-Options
			if (strtolower(APP_SECURITY_FRAMEOPTIONS ?? '') == 'none') {
				DevblocksPlatform::noop();
			} else if (strtolower(APP_SECURITY_FRAMEOPTIONS ?? '') == 'deny') {
				DevblocksPlatform::services()->http()->setHeader('X-Frame-Options', 'DENY');
			} else {
				DevblocksPlatform::services()->http()->setHeader('X-Frame-Options', 'SAMEORIGIN');
			}
		}
		
		// Encoding (mbstring)
		mb_internal_encoding(LANG_CHARSET_CODE);
		if(function_exists('mb_regex_encoding'))
			mb_regex_encoding(LANG_CHARSET_CODE);
		
		// (Security) Portal proxy headers are written into URLs, pages and scripts, so only keep them
		// when they're a plain hostname and path
		self::sanitizeProxyHeaders();
		
		// [JAS] [MDF]: Automatically determine the relative webpath to Devblocks files
		//$proxyhost = $_SERVER['HTTP_DEVBLOCKSPROXYHOST'] ?? null;
		$proxybase = $_SERVER['HTTP_DEVBLOCKSPROXYBASE'] ?? null;
	
		// App path (always backend)
	
		$app_self = $_SERVER["SCRIPT_NAME"];
		
		if(DEVBLOCKS_REWRITE) {
			$pos = strrpos($app_self,'/');
			$app_self = substr($app_self,0,$pos) . '/';
		} else {
			$pos = strrpos($app_self,'index.php');
			if(false === $pos) $pos = strrpos($app_self,'ajax.php');
			$app_self = substr($app_self,0,$pos);
		}
		
		// Context path (abstracted: proxies or backend)
		
		if(!empty($proxybase)) { // proxy
			$context_self = $proxybase . '/';
		} else { // non-proxy
			$context_self = $app_self;
		}
		
		@define('DEVBLOCKS_WEBPATH',$context_self);
		@define('DEVBLOCKS_APP_WEBPATH',$app_self);
		
		// Enable the second-level cache
		
		$cache = DevblocksPlatform::services()->cache();
		
		if(false != ($cacher_extension_id = DevblocksPlatform::getPluginSetting('devblocks.core', 'cacher.extension_id', null))) {
			$cacher_params = DevblocksPlatform::getPluginSetting('devblocks.core', 'cacher.params_json', array(), true);
			$cache->setEngine($cacher_extension_id, $cacher_params);
		}
		
		// Register shutdown function
		register_shutdown_function(array('DevblocksPlatform','shutdown'));
	}
	
	static function shutdown() : void {
		// Trigger changed context events
		Extension_DevblocksContext::flushTriggerChangedContextsEvents();
		
		if(class_exists('CerberusContexts'))
			CerberusContexts::flush();
		
		// Clean up any temporary files
		while(null != ($tmpfile = array_pop(self::$_tmp_files))) {
			if(file_exists($tmpfile))
				unlink($tmpfile);
		}
		
		// Persist the registry
		$registry = DevblocksPlatform::services()->registry();
		$registry->save();
		
		// Handle queue message status updates
		$queue_service = DevblocksPlatform::services()->queue();
		$queue_service->publish();
		
		// Publish aggregated metrics
		$metrics = DevblocksPlatform::services()->metrics();
		$metrics->publish();
	}

	static function setHandlerSession($class) : void {
		if(!empty($class) && class_exists($class, true))
			self::$handlerSession = $class;
	}
	
	static function getHandlerSession() {
		return self::$handlerSession;
	}
	
	/**
	 * Drop portal proxy headers (`DevblocksProxyHost`, `DevblocksProxyBase`) that aren't a plain
	 * hostname (with an optional port) and URL path.
	 */
	private static bool $_has_client_proxy_headers = false;
	
	/**
	 * Whether this request arrived with portal proxy headers of its own (from a proxy or a client),
	 * rather than ones the portal route filled in. Responses built from them shouldn't be cached by URL.
	 */
	static function hasClientProxyHeaders() : bool {
		return self::$_has_client_proxy_headers;
	}
	
	static function sanitizeProxyHeaders() : void {
		self::$_has_client_proxy_headers = isset($_SERVER['HTTP_DEVBLOCKSPROXYHOST'])
			|| isset($_SERVER['HTTP_DEVBLOCKSPROXYBASE'])
			|| isset($_SERVER['HTTP_DEVBLOCKSPROXYSSL']);
		
		$host = $_SERVER['HTTP_DEVBLOCKSPROXYHOST'] ?? null;
		$base = $_SERVER['HTTP_DEVBLOCKSPROXYBASE'] ?? null;
		
		if(null !== $host && !self::isValidProxyHost($host))
			unset($_SERVER['HTTP_DEVBLOCKSPROXYHOST'], $_SERVER['HTTP_DEVBLOCKSPROXYBASE'], $_SERVER['HTTP_DEVBLOCKSPROXYSSL']);
		
		if(null !== $base && !self::isValidProxyBase($base))
			unset($_SERVER['HTTP_DEVBLOCKSPROXYHOST'], $_SERVER['HTTP_DEVBLOCKSPROXYBASE'], $_SERVER['HTTP_DEVBLOCKSPROXYSSL']);
	}
	
	static function isValidProxyHost($host) : bool {
		return is_string($host)
			&& 1 === preg_match('/^([A-Za-z0-9](?:[A-Za-z0-9.\-]*[A-Za-z0-9])?|\[[0-9A-Fa-f:.]+\])(:\d{1,5})?$/', $host);
	}
	
	static function isValidProxyBase($base) : bool {
		return is_string($base)
			&& 1 === preg_match('#^(/[A-Za-z0-9._~%\-/]*)?$#', $base)
			&& !str_contains($base, '//');
	}
	
	static function redirect(DevblocksHttpIO $httpIO, $wait_secs=0) : never {
		$url_service = DevblocksPlatform::services()->url();
		
		session_write_close();
		
		$url = $url_service->writeDevblocksHttpIO($httpIO, true);
		
		DevblocksPlatform::services()->http()->setHeader('Location', $url);
		
		if($wait_secs)
			sleep($wait_secs);
			
		DevblocksPlatform::exit(302);
	}
	
	static function redirectURL($url, $wait_secs=0) : never {
		if(empty($url)) {
			$url_service = DevblocksPlatform::services()->url();
			$url = $url_service->writeNoProxy('', true);
		}
		
		session_write_close();
		
		DevblocksPlatform::services()->http()->setHeader('Location', $url);
		
		if($wait_secs)
			sleep($wait_secs);
		
		DevblocksPlatform::exit(302);
	}
	
	static function exit(int $status_code=200) : never {
		if(!headers_sent() && $status_code && php_sapi_name() != 'cli')
			http_response_code($status_code);
		
		exit;
	}
	
	static function dieWithHttpError($message, $status_code=500) : never {
		$message = DevblocksPlatform::strEscapeHtml($message);
		self::dieWithHttpErrorRaw($message, $status_code);
	}
	
	static function dieWithHttpErrorHtml($message, $status_code=500) : never {
		self::dieWithHttpErrorRaw($message, $status_code);
	}
	
	static function dieWithHttpErrorRaw($message, $status_code=500) : never {
		if(!headers_sent() && php_sapi_name() != 'cli') {
			switch ($status_code) {
				case 403: // Forbidden
				case 404: // Not found
				case 500: // Internal server error
				case 501: // Not implemented
				case 503: // Service unavailable
					http_response_code($status_code);
					break;
				
				default:
					http_response_code($status_code);
					break;
			}
		}
		
		die($message);
	}
	
	static function markContextChanged($context, $context_ids) {
		if(empty($context_ids))
			return;
		
		if(!is_array($context_ids))
			$context_ids = [$context_ids];
		
		Extension_DevblocksContext::markContextChanged($context, $context_ids);
	}
};

class DevblocksException extends Exception {
};

function devblocks_autoload($className) {
	$classloader = _DevblocksClassLoadManager::getInstance();
	return $classloader->loadClass($className);
}

// Register Devblocks class loader
spl_autoload_register('devblocks_autoload');