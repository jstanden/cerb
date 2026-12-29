<?php

use Twig\Error\SyntaxError;
use Twig\Lexer;
use Twig\Markup;
use Twig\NodeVisitor\NodeVisitorInterface;
use Twig\Sandbox\SecurityNotAllowedFilterError;
use Twig\Sandbox\SecurityNotAllowedFunctionError;
use Twig\Sandbox\SecurityNotAllowedMethodError;
use Twig\Sandbox\SecurityNotAllowedPropertyError;
use Twig\Sandbox\SecurityNotAllowedTagError;
use Twig\Sandbox\SecurityPolicyInterface;
use Twig\Source;
use Twig\Template;

class _DevblocksTwigSecurityPolicy implements SecurityPolicyInterface {
	private $allowedTags;
	private $allowedFilters;
	private $allowedMethods;
	private $allowedProperties;
	private $allowedFunctions;
	
	public function __construct(array $allowedTags = [], array $allowedFilters = [], array $allowedMethods = [], array $allowedProperties = [], array $allowedFunctions = []) {
		$this->allowedTags = $allowedTags;
		$this->allowedFilters = $allowedFilters;
		$this->setAllowedMethods($allowedMethods);
		$this->allowedProperties = $allowedProperties;
		$this->allowedFunctions = $allowedFunctions;
	}
	
	public function setAllowedTags(array $tags): void {
		$this->allowedTags = $tags;
	}
	
	public function setAllowedFilters(array $filters): void {
		$this->allowedFilters = $filters;
	}
	
	public function setAllowedMethods(array $methods): void {
		$this->allowedMethods = [];
		foreach ($methods as $class => $m) {
			$this->allowedMethods[$class] = array_map(function ($value) { return strtr($value, 'ABCDEFGHIJKLMNOPQRSTUVWXYZ', 'abcdefghijklmnopqrstuvwxyz'); }, \is_array($m) ? $m : [$m]);
		}
	}
	
	public function setAllowedProperties(array $properties): void {
		$this->allowedProperties = $properties;
	}
	
	public function setAllowedFunctions(array $functions): void {
		$this->allowedFunctions = $functions;
	}

	// Readers so a caller can DERIVE a stricter policy from the standard one (start from what's allowed here,
	// subtract) instead of duplicating these lists and silently drifting from them. Used by the agent
	// filesystem's `|` pipelines, which evaluate model-authored templates and drop the `cerb_*`/`dns_*`
	// functions. See Cerb\Agent\Filesystem::_scriptPolicy().

	public function getAllowedTags(): array {
		return $this->allowedTags;
	}

	public function getAllowedFilters(): array {
		return $this->allowedFilters;
	}

	public function getAllowedMethods(): array {
		return $this->allowedMethods;
	}

	public function getAllowedProperties(): array {
		return $this->allowedProperties;
	}

	public function getAllowedFunctions(): array {
		return $this->allowedFunctions;
	}

	// Twig 3.28+ also passes the tests used by a template. Tests (e.g. `is record type`) aren't allow-listed,
	// except `constant`, which compares to a PHP constant like the excluded constant() function.
	public function checkSecurity($tags, $filters, $functions, array $tests = []): void {
		if(\in_array('constant', $tests))
			throw new \Twig\Sandbox\SecurityError('Test "constant" is not allowed.');
		
		foreach ($tags as $tag) {
			if (!\in_array($tag, $this->allowedTags)) {
				throw new SecurityNotAllowedTagError(sprintf('Tag "%s" is not allowed.', $tag), $tag);
			}
		}
		
		foreach ($filters as $filter) {
			if (!\in_array($filter, $this->allowedFilters)) {
				throw new SecurityNotAllowedFilterError(sprintf('Filter "%s" is not allowed.', $filter), $filter);
			}
		}
		
		foreach ($functions as $function) {
			if (!\in_array($function, $this->allowedFunctions)) {
				throw new SecurityNotAllowedFunctionError(sprintf('Function "%s" is not allowed.', $function), $function);
			}
		}
	}
	
	public function checkMethodAllowed($obj, $method): void {
		if ($obj instanceof Template || $obj instanceof Markup) {
			return;
		}
		
		// Allow
		if($method == '__toString')
			return;
		
		$allowed = false;
		$method = strtr($method, 'ABCDEFGHIJKLMNOPQRSTUVWXYZ', 'abcdefghijklmnopqrstuvwxyz');
		foreach ($this->allowedMethods as $class => $methods) {
			if ($obj instanceof $class) {
				$allowed = \in_array($method, $methods);
				
				break;
			}
		}
		
		if (!$allowed) {
			$class = \get_class($obj);
			throw new SecurityNotAllowedMethodError(sprintf('Calling "%s" method on a "%s" object is not allowed.', $method, $class), $class, $method);
		}
	}
	
	public function checkPropertyAllowed($obj, $property): void {
		// Everything in our dictionary is okay
		if($obj instanceof DevblocksDictionaryDelegate)
			return;
		
		// Allow SimpleXMLElement objects
		if($obj instanceof SimpleXMLElement)
			return;
		
		$allowed = false;
		foreach ($this->allowedProperties as $class => $properties) {
			if ($obj instanceof $class) {
				$allowed = \in_array($property, \is_array($properties) ? $properties : [$properties]);
				
				break;
			}
		}
		
		if (!$allowed) {
			$class = \get_class($obj);
			throw new SecurityNotAllowedPropertyError(sprintf('Calling "%s" property on a "%s" object is not allowed.', $property, $class), $class, $property);
		}
	}
}

/**
 * A Cerb-owned Twig\Environment subclass that resolves bare template names
 * (e.g. {{prompt_email}}) lazily from a DevblocksDictionaryDelegate.
 *
 * This holds the undefined-variable callback state directly so that Cerb no
 * longer needs to fork Twig's Environment/ExtensionSet. The compiled templates
 * emitted by _DevblocksContextVariable call getUndefinedVariable() on this
 * instance via $this->env.
 */
class _DevblocksTwigEnvironment extends \Twig\Environment {
	private array $_variableCallbacks = [];

	public function registerUndefinedVariableCallback(callable $callable): void {
		$this->_variableCallbacks = [$callable];
	}

	public function getUndefinedVariableCallbacks(): array {
		return $this->_variableCallbacks;
	}

	/**
	 * Attempts to get a value for an undefined variable from the registered callback(s).
	 *
	 * @param string $name The undefined variable
	 * @return mixed
	 */
	public function getUndefinedVariable($name) {
		foreach($this->_variableCallbacks as $callback) {
			if(false !== ($variable = $callback($name)))
				return $variable;
		}

		return null;
	}
	
	/**
	 * A compiled template's class identity has to include its escaping mode. Without it, two templates
	 * with identical source but different `autoescape` settings share one compiled form, and whichever
	 * compiled first in the request decides the escaping for both.
	 *
	 * Keep the strategy tag ahead of any `___<index>` suffix -- loadTemplate() appends that itself, so a
	 * tag placed after it makes the two derivations disagree for embedded templates.
	 */
	public function getTemplateClass(string $name, ?int $index = null): string {
		$suffix = (null === $index) ? '' : '___' . $index;
		$tag = '';
		
		if($this->hasExtension(\Twig\Extension\EscaperExtension::class)) {
			$strategy = $this->getExtension(\Twig\Extension\EscaperExtension::class)->getDefaultStrategy($name);
			$tag = '_esc' . (false === $strategy ? 'off' : preg_replace('/[^A-Za-z0-9]/', '', (string) $strategy));
		}
		
		return parent::getTemplateClass($name, null) . $tag . $suffix;
	}
}

class _DevblocksTemplateBuilder {
	private $_twig = null;
	private $_errors = [];

	private function __construct($autoescaping=false) {
		$this->_twig = new _DevblocksTwigEnvironment(new \Twig\Loader\ArrayLoader([]), [
			'cache' => false,
			'debug' => false,
			'strict_variables' => false,
			'auto_reload' => true,
			'trim_blocks' => true,
			'autoescape' => $autoescaping,
		]);
		
		if(class_exists('_DevblocksTwigExtensions', true)) {
			$this->_twig->addExtension(new _DevblocksTwigExtensions());

			// Swap bare-name reads for nodes that fall back to the dictionary delegate
			$this->_twig->addNodeVisitor(new _DevblocksUndefinedVariableNodeVisitor());

			// Sandbox Twig
			
			$tags = [
				'apply',
				//'autoescape',
				//'block',
				'do',
				//'embed',
				//'extends',
				//'flush',
				'for',
				//'from',
				'if',
				//'import',
				//'include',
				//'macro',
				'sandbox',
				'set',
				//'use',
				'verbatim',
				'with',
			];
			
			$filters = [
				'alphanum',
				'append',
				'base_convert',
				'base64_encode',
				'base64_decode',
				'base64url_encode',
				'base64url_decode',
				'bin2hex',
				'bytes_pretty',
				'cerb_translate',
				'context_alias',
				'context_name',
				'csv',
				'date_pretty',
				'hash',
				'hash_hmac',
				'hex2bin',
				'html_to_text',
				'image_info',
				'indent',
				'json_pretty',
				'kata_encode',
				'markdown_to_html',
				'md5',
				'number_pretty',
				'parse_csv',
				'parse_emails',
				'parse_user_agent',
				'parse_url',
				'permalink',
				'qp_decode',
				'qp_encode',
				'quote',
				'regexp',
				'repeat',
				'secs_pretty',
				'sha1',
				'spaceless',
				'split_crlf',
				'split_csv',
				'stat',
				'str_pos',
				'str_sub',
				'strip_data_uris',
				'strip_lines',
				'strip_pem_blocks',
				'strip_url_querystrings',
				'tokenize',
				'truncate',
				'unescape',
				'url_decode',
				'values',
				'xml_encode',
				
				'abs',
				'batch',
				'capitalize',
				'column',
				'convert_encoding',
				'date',
				'date_modify',
				'default',
				'e',
				'escape',
				'filter',
				'first',
				'format',
				'join',
				'json_encode',
				'keys',
				'last',
				'length',
				'lower',
				'map',
				'merge',
				'nl2br',
				'number_format',
				'raw',
				'reduce',
				'replace',
				'reverse',
				'round',
				'slice',
				'sort',
				'split',
				'striptags',
				'title',
				'trim',
				'upper',
				'url_encode',
			];
			
			$functions = [
				'array_column',
				'array_combine',
				'array_count_values',
				'array_diff',
				'array_extract_keys',
				'array_fill_keys',
				'array_intersect',
				'array_matches',
				'array_sort_keys',
				'array_sum',
				'array_unique',
				'array_values',
				'cerb_automation',
				'cerb_avatar_image',
				'cerb_avatar_url',
				'cerb_calendar_get_relative_date',
				'cerb_calendar_time_elapsed',
				'cerb_current_worker',
				'cerb_extract_mentions',
				'cerb_extract_uris',
				'cerb_file_downloadable',
				'cerb_file_url',
				'cerb_has_priv',
				'cerb_placeholders_list',
				'cerb_plugin_enabled',
				'cerb_record_readable',
				'cerb_record_writeable',
				'cerb_workflow_config',
				'cerb_workflow_resources',
				'cerb_url',
				'clamp_float',
				'clamp_int',
				'date_lerp',
				'dict_set',
				'dict_unset',
				'dns_get_record',
				'dns_host_by_ip',
				'json_decode',
				'jsonpath_set',
				'kata_parse',
				'placeholders_list',
				'random_string',
				'regexp_match_all',
				'shuffle',
				'uuid',
				'validate_email',
				'validate_number',
				'vobject_parse',
				'xml_attr',
				'xml_attrs',
				'xml_decode',
				'xml_encode',
				'xml_tag',
				'xml_xpath',
				'xml_xpath_ns',
				'xml_xpath_remove',
				
				'attribute',
				//'block',
				//'constant',
				'cycle',
				'date',
				//'dump',
				//'include',
				'max',
				'min',
				//'parent',
				'random',
				'range',
				//'source',
				//'template_from_string',
			];
			
			$methods = [
				'SimpleXMLElement' => ['__toString'],
			];
			
			$properties = [
				'SimpleXMLElement' => ['*'],
			];
			
			$policy = new _DevblocksTwigSecurityPolicy($tags, $filters, $methods, $properties, $functions);
			$sandbox = new \Twig\Extension\SandboxExtension($policy, true);
			$this->_twig->addExtension($sandbox);
		}
	}
	
	/**
	 *
	 * @return _DevblocksTemplateBuilder
	 */
	static function getInstance() {
		static $instance = null;
		if(null == $instance) {
			$instance = new _DevblocksTemplateBuilder();
		}
		return $instance;
	}
	
	static function newInstance($autoescaping=false) {
		return new _DevblocksTemplateBuilder($autoescaping);
	}

	/**
	 * @return \Twig\Environment
	 */
	public function getEngine() {
		return $this->_twig;
	}
	
	/**
	 * @return array
	 */
	public function getErrors() {
		return $this->_errors;
	}
	
	public function getLastError() {
		if(!$this->_errors)
			return false;
		
		return reset($this->_errors);
	}
	
	private function _setUp() {
		$this->_errors = [];
	}
	
	private function _tearDown() {
	}
	
	function setLexer(Lexer $lexer) {
		$this->_twig->setLexer($lexer);
	}
	
	function tokenize($templates) {
		$tokens = [];
		
		if(!is_array($templates))
			$templates = array($templates);

		foreach($templates as $template) {
			try {
				if(!($template instanceof Source))
					$template = new Source((string) $template, '');
				
				$token_stream = $this->_twig->tokenize($template); /* @var $token_stream \Twig\TokenStream */
				$node_stream = $this->_twig->parse($token_stream); /* @var $node_stream \Twig\Node\ModuleNode */
	
				$visitor = new _DevblocksTwigExpressionVisitor();
				$traverser = new \Twig\NodeTraverser($this->_twig);
				$traverser->addVisitor($visitor);
				$traverser->traverse($node_stream);
				
				//var_dump($visitor->getFoundTokens());
				$tokens = array_merge($tokens, $visitor->getFoundTokens());
				
			} catch(Throwable $e) {
				//var_dump($e->getMessage());
			}
		}
		
		$tokens = array_unique($tokens);
		
		return $tokens;
	}
	
	function stripModifiers($array) {
		array_walk($array, array($this,'_stripModifiers'));
		return $array;
	}
	
	function _stripModifiers(&$item, $key) {
		if(false != ($pos = strpos($item, '|'))) {
			$item = substr($item, 0, $pos);
		}
	}
	
	function addFilter(\Twig\TwigFilter $filter) {
		$this->_twig->addFilter($filter);
	}
	
	function addFunction(\Twig\TwigFunction $function) {
		$this->_twig->addFunction($function);
	}
	
	/**
	 *
	 * @param string $template
	 * @param array $vars
	 * @return string
	 */
	function build($template, $dict, $lexer = null) {
		if($lexer && is_array($lexer)) {
			$this->setLexer(new Lexer($this->_twig, $lexer));
		}
		
		$this->_setUp();
		$out = '';
		
		if(is_array($dict))
			$dict = new DevblocksDictionaryDelegate($dict);
		
		try {
			if(!is_null($template)) {
				$template = $this->_twig->createTemplate($template);
				$this->_twig->registerUndefinedVariableCallback([$dict, 'delegateUndefinedVariable']);
				
				$out = $template->render([]);
			}
			
		} catch(ArgumentCountError $e) {
			$this->_errors[] = "Argument count error";
			
		} catch(SyntaxError $e) {
			$this->_errors[] = sprintf("%s (line %d)",
				$e->getRawMessage(),
				$e->getTemplateLine()
			);
			
		} catch(Throwable $e) {
			$this->_errors[] = $e->getMessage();
		}
		$this->_tearDown();
		
		if($lexer) {
			$this->setLexer(new Lexer($this->_twig));
		}

		if(!empty($this->_errors))
			return false;
		
		return $out;
	}
};

class DevblocksDictionaryDelegate implements JsonSerializable, IteratorAggregate {
	private $_dictionary = [];
	private $_cached_contexts = null;
	private $_null = null;
	
	function __construct($dictionary) {
		if(!is_array($dictionary))
			$dictionary = [];
		
		if(is_array($dictionary))
		foreach($dictionary as $k => $v) {
			if(DevblocksPlatform::strStartsWith($k, 'var_') && is_array($v)) {
				foreach($v as $id => $values) {
					if(is_array($values) && isset($values['_context'])) {
						$dictionary[$k][$id] = new DevblocksDictionaryDelegate($values);
					}
				}
			}
		}
		
		$this->_dictionary = $dictionary;
		
		// Reconstitute
		if(null != ($expandable_keys = $this->get('__expandable'))) {
			foreach($expandable_keys as $k) {
				if(null == ($node = $this->getKeyPath($k, null)))
					continue;
				
				if($node instanceof DevblocksDictionaryDelegate)
					continue;
				
				$this->setKeyPath($k, DevblocksDictionaryDelegate::instance($node));
			}
			$this->unset('__expandable');
		}
	}
	
	public static function instance($values) {
		if($values instanceof DevblocksDictionaryDelegate)
			return $values;
		
		if(!is_array($values))
			$values = [];
		
		return new DevblocksDictionaryDelegate($values);
	}
	
	public function getIterator() : ArrayIterator {
		return new ArrayIterator($this->_dictionary);
	}
	
	function __toString() {
		$dictionary = $this->getDictionary(null, false);
		return DevblocksPlatform::strFormatJson(json_encode($dictionary));
	}
	
	function jsonSerialize(): array {
		return $this->_dictionary;
	}

	public function __set($name, $value) {
		// Clear the context cache if we're dynamically adding new contexts
		if(DevblocksPlatform::strEndsWith($name, '__context'))
			$this->clearCaches();
		
		$this->_dictionary[$name] = $value;
	}
	
	public function __unset($name) {
		$removed = $this->_dictionary[$name] ?? null; 
		unset($this->_dictionary[$name]);
		return $removed;
	}
	
	public function clearCaches() {
		$this->_cached_contexts = null;
	}
	
	private function _cacheContexts() {
		$contexts = [];
		
		// Match our root context
		if(array_key_exists('_context', $this->_dictionary)) {
			$contexts[''] = [
				'key' => '_context',
				'prefix' => '',
				'context' => $this->_dictionary['_context'],
				'len' => 0,
			];
		}
		
		// Find the embedded contexts for each token
		foreach(array_keys($this->_dictionary) as $key) {
			$matches = [];
			
			if(preg_match('#(.*)__context#', $key, $matches)) {
				$contexts[$matches[1]] = array(
					'key' => $key,
					'prefix' => $matches[1] . '_',
					'context' => $this->_dictionary[$key],
					'len' => strlen($matches[1]),
				);
			}
		}
		
		DevblocksPlatform::sortObjects($contexts, '[len]', true);
		
		$this->_cached_contexts = $contexts;
	}
	
	public function getContextsForName($name) {
		if(is_null($this->_cached_contexts))
			$this->_cacheContexts();
		
		if(!is_array($this->_cached_contexts))
			return [];
		
		return array_filter($this->_cached_contexts, function($context) use ($name) {
			return substr($name, 0, strlen($context['prefix'])) == $context['prefix'];
		});
	}
	
	public function get($name, $default=null) {
		$value = $this->$name;
		
		if(!is_null($value))
			return $value;
		
		return $default;
	}
	
	public function getKeyPath($name, $default=null, $delimiter='.') {
		$queue = $this->_getPathFromText($name, $delimiter);
		
		$ptr =& $this->_dictionary;
		
		if(is_array($queue))
		while(null !== ($k = array_shift($queue))) {
			if(is_array($ptr)) {
				if(!array_key_exists($k, $ptr)) {
					return $default;
				}
				
				if($ptr instanceof DevblocksDictionaryDelegate) {
					$ptr = $ptr->get($k);
				} else {
					$ptr =& $ptr[$k];
				}
				
			} else {
				if(empty($queue)) {
					return $ptr;
				}
			}
		}
		
		return $ptr;
	}
	
	public function set($name, $value) {
		return $this->$name = $value;
	}
	
	public function _getPathFromText($name, $delimiter='.') {
		return explode($delimiter, $name);
	}
	
	public function setKeyPath($name, $value, $delimiter='.') {
		$queue = $this->_getPathFromText($name, $delimiter);
		
		$ptr =& $this->_dictionary;
		
		if(is_array($queue))
		while(null !== ($k = array_shift($queue))) {
			if(!array_key_exists($k, $ptr) || is_null($ptr[$k])) {
				$ptr[$k] = [];
				$ptr =& $ptr[$k];
				
			} else if(!is_array($ptr[$k])) {
				if($queue)
					return false;
				
				$ptr =& $ptr[$k];
				
			} else {
				$ptr =& $ptr[$k];
			}
		}
		
		$ptr = $value;
		
		return $ptr;
	}
	
	public function setPush($key, $value, $delimiter='.') {
		if(false !== strpos($key, $delimiter)) {
			$current_value = $this->getKeyPath($key, [], $delimiter);
		} else {
			$current_value = $this->get($key, []);
		}
		
		if(!is_array($current_value))
			$current_value = [$current_value];
		
		if(is_array($value) && !DevblocksPlatform::arrayIsIndexed($value)) {
			foreach($value as $kk => $vv)
				$current_value[$kk] = $vv;
		} else {
			array_push($current_value, $value);
		}
		
		return $this->setKeyPath($key, $current_value, $delimiter);
	}
	
	public function unset($name) {
		return $this->__unset($name);
	}
	
	public function unsetKeyPath($name, $delimiter='.') {
		$path = $this->_getPathFromText($name, $delimiter);
		
		$ptr =& $this->_dictionary;
		
		while(null !== ($k = array_shift($path))) {
			if(!is_array($ptr) || !array_key_exists($k, $ptr)) {
				return false;
			}
			
			if(0 == count($path)) {
				unset($ptr[$k]);
				return true;
				
			} else {
				$ptr =& $ptr[$k];
			}
		}
		
		return false;
	}
	
	public function &__get($name) {
		$name = $this->defuzzName($name);
		
		if($this->exists($name)) {
			return $this->_dictionary[$name];
		}
		
		// Lazy load
		
		$contexts = $this->getContextsForName($name);
		
		$is_cache_invalid = false;
		
		if(is_array($contexts))
		foreach($contexts as $context_data) {
			$context_ext = $this->_dictionary[$context_data['key']];
			
			$token = substr($name, strlen($context_data['prefix']));
			
			if(null == ($context = Extension_DevblocksContext::getByAlias($context_ext, true)))
				continue;
			
			if(!method_exists($context, 'lazyLoadContextValues'))
				continue;
	
			$local = $this->getDictionary($context_data['prefix'], false);
			
			// Push the context into the stack so we can track ancestry
			CerberusContexts::pushStack($context_data['context']);
			
			if(!($loaded_values = $context->lazyLoadContextValues($token, $local)) || !is_array($loaded_values))
				continue;
			
			foreach($loaded_values as $k => $v) {
				$new_key = $context_data['prefix'] . $k;
				
				// Only invalidate the cache if we loaded new contexts the first time
				if(DevblocksPlatform::strEndsWith($new_key, '__context')
					&& !array_key_exists($new_key, $this->_dictionary)) {
					$is_cache_invalid = true;
				}
				
				if($k == '_types') {
					// If the parent has a `_types` key, append these values to it
					if(array_key_exists('_types', $this->_dictionary)) {
						foreach($v as $type_k => $type_v) {
							$this->_dictionary['_types'][$context_data['prefix'] . $type_k] = $type_v;
						}
					}
					continue;
				}
				
				// The getDictionary() call above already filters out _labels and _types
				
				if(array_key_exists($new_key, $this->_dictionary) && is_array($this->_dictionary[$new_key]) && is_array($v)) {
					$this->_dictionary[$new_key] = array_merge($this->_dictionary[$new_key], $v);
				} else {
					$this->_dictionary[$new_key] = $v;
				}
			}
		}
		
		if($is_cache_invalid)
			$this->clearCaches();
		
		if(is_array($contexts))
		for($n=0, $n_len=count($contexts); $n < $n_len; $n++) {
			CerberusContexts::popStack();
		}
		
		if(!array_key_exists($name, $this->_dictionary)) {
			// If the key isn't found and we invalidated the cache, recurse
			if($is_cache_invalid) {
				return $this->__get($name);
			} else {
				return $this->_null;
			}
		}
		
		return $this->_dictionary[$name];
	}
	
	// This lazy loads, and 'exists' doesn't.
	public function __isset($name) {
		if(null !== (@$this->__get($name)))
			return true;
		
		return false;
	}
	
	// Handle fuzzy key expansion
	public function defuzzName($name) {
		if($name == 'custom_') {
			return 'custom';
			
		} else if (DevblocksPlatform::strEndsWith($name, '_')) {
			$id_key = $name . 'id';
			$loaded_key = $name . '_loaded';
			
			// If the record was previously loaded
			if($this->exists($loaded_key,false)) {
				return $loaded_key;
				
			// If the ID is zero, consider the record previously loaded
			} else if($this->exists($id_key,false) && 0 == $this->get($id_key)) {
				return $id_key;
			}
		}
		
		return $name;
	}
	
	public function exists($name, $is_fuzzy=true) {
		if($is_fuzzy) {
			$name = $this->defuzzName($name);
		}
		
		return array_key_exists($name, $this->_dictionary);
	}
	
	public function delegateUndefinedVariable($name) {
		return $this->get($name);
	}
	
	public function getDictionary($with_prefix='', $with_meta=true, $add_prefix=null) {
		$dict = $this->_dictionary;

		if(!is_string($with_prefix))
			$with_prefix = strval($with_prefix);
		
		if(!$with_meta) {
			unset($dict['_labels']);
			unset($dict['_types']);
			unset($dict['__simulator_output']);
			unset($dict['__trigger']);
			unset($dict['__exit']);
		}
		
		// Convert any nested dictionaries to arrays
		array_walk_recursive($dict, function(&$v) use ($with_meta, $add_prefix) {
			if($v instanceof DevblocksDictionaryDelegate)
				$v = $v->getDictionary('', $with_meta, $add_prefix);
		});
		
		if(!$with_prefix && !$add_prefix)
			return $dict;

		$new_dict = [];
		
		foreach($dict as $k => $v) {
			$len = strlen($with_prefix);
			if(0 == strcasecmp($with_prefix, substr($k,0,$len))) {
				$new_dict[$add_prefix . substr($k,$len)] = $v;
			}
		}
		
		return $new_dict;
	}
	
	public function scrubKeys($prefix) {
		if(is_array($this->_dictionary))
		foreach(array_keys($this->_dictionary) as $key) {
			if(DevblocksPlatform::strStartsWith($key, $prefix))
				unset($this->_dictionary[$key]);
		}
	}
	
	public function scrubKeySuffix($suffix) {
		if(is_array($this->_dictionary))
		foreach(array_keys($this->_dictionary) as $key) {
			if(DevblocksPlatform::strEndsWith($key, $suffix))
				unset($this->_dictionary[$key]);
		}
	}
	
	public function scrubKeyPathPrefix($name, $prefix, $delimiter='.') {
		$path = $this->_getPathFromText($name, $delimiter);
		
		$ptr =& $this->_dictionary;
		
		if(is_array($path))
		foreach($path as $k) {
			if(!array_key_exists($k, $ptr)) {
				return false;
			}
			
			$ptr =& $ptr[$k];
		}
		
		if(is_array($ptr))
		foreach(array_keys($ptr) as $key) {
			if(DevblocksPlatform::strStartsWith($key, $prefix))
				unset($ptr[$key]);
		}
		
		return true;
	}
	
	public function scrubKeyPathSuffix($name, $suffix, $delimiter='.') {
		$path = $this->_getPathFromText($name, $delimiter);
		
		$ptr =& $this->_dictionary;
		
		if(is_array($path))
		foreach($path as $k) {
			if(!array_key_exists($k, $ptr)) {
				return false;
			}
			
			$ptr =& $ptr[$k];
		}
		
		if(is_array($ptr))
		foreach(array_keys($ptr) as $key) {
			if(DevblocksPlatform::strEndsWith($key, $suffix))
				unset($ptr[$key]);
		}
		
		return true;
	}
	
	public function extract($prefix) {
		$values = [];
		
		if(is_array($this->_dictionary))
		foreach(array_keys($this->_dictionary) as $key) {
			if(DevblocksPlatform::strStartsWith($key, $prefix)) {
				$new_key = substr($key, strlen($prefix));
				$values[$new_key] = $this->_dictionary[$key];
			}
		}
		
		return DevblocksDictionaryDelegate::instance($values);
	}
	
	public function mergeKeys($key_prefix, $values) {
		if(!is_iterable($values))
			return;
		
		foreach($values as $key => $value) {
			$this->set($key_prefix . $key,  $value);
		}
	}
	
	public function merge($token_prefix, $label_prefix, $src_labels, $src_values) {
		$dst_labels =& $this->_dictionary['_labels'];
		
		if(!is_array($dst_labels))
			return false;
		
		$dst_values =& $this->_dictionary;
		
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
	
	/**
	 * @param mixed $model
	 * @param string $context
	 * @param array $keys
	 * @return DevblocksDictionaryDelegate|null
	 */
	public static function getDictionaryFromModel($model, string $context, array $keys=[]) {
		if(is_array($model) && array_key_exists('id', $model)) {
			$model_id = $model['id'];
		} elseif(is_object($model)) {
			$model_id = $model->id;
		} else {
			return null;
		}
		
		$dicts = DevblocksDictionaryDelegate::getDictionariesFromModels(
			[$model_id => $model],
			$context,
			$keys
		);
		
		if(array_key_exists($model_id, $dicts))
			return $dicts[$model_id];
	
		return null;
	}
	
	public static function getDictionariesFromModels(array $models, $context, array $keys=[]) {
		$dicts = [];
		
		if(empty($models)) {
			return [];
		}
		
		$was_stack_max_empty_depth = CerberusContexts::setStackMaxEmptyDepth(1);
		
		foreach($models as $model_id => $model) {
			$labels = $values = [];
			
			if($context == CerberusContexts::CONTEXT_APPLICATION) {
				$values = ['_context' => $context, 'id' => 0, '_label' => 'Cerb'];
			} else {
				CerberusContexts::getContext($context, $model, $labels, $values, null, true, true);
			}
			
			if(isset($values['id']))
				$dicts[$model_id] = DevblocksDictionaryDelegate::instance($values);
		}
		
		if($context == CerberusContexts::CONTEXT_ADDRESS)
			$keys = array_merge($keys, ['contact__label']);
		
		// Batch load extra keys
		if(is_array($keys) && !empty($keys))
		foreach(array_unique($keys) as $key) {
			DevblocksDictionaryDelegate::bulkLazyLoad($dicts, $key);
		}
		
		CerberusContexts::setStackMaxEmptyDepth($was_stack_max_empty_depth);
		
		return $dicts;
	}
	
	public static function bulkLazyLoad(array $dicts, $token, $skip_meta=false) {
		if(empty($dicts))
			return;
		
		/** @var $dicts DevblocksDictionaryDelegate[] */
		
		// Examine contexts on the first dictionary
		$first_dict = reset($dicts);
		
		if(!($first_dict instanceof DevblocksDictionaryDelegate))
			return;
		
		if($first_dict->exists($token))
			return;
		
		// Get the list of embedded contexts
		$contexts = $first_dict->getContextsForName($token);
		
		foreach($contexts as $context_prefix => $context_data) {
			// The top-level context is always loaded
			if(empty($context_prefix))
				continue;
			
			$id_counts = [];
			
			foreach($dicts as $dict) {
				$id_key = $context_prefix . '_id';
				$id = $dict->$id_key;
				
				// Nothing to preload for a dictionary without this link
				if(!$id)
					continue;
				
				if(!isset($id_counts[$id])) {
					$id_counts[$id] = 1;
					
				} else {
					$id_counts[$id]++;
				}
			}
			
			if(!$id_counts)
				continue;
			
			// Preload the contexts before lazy loading
			if(($context_ext = Extension_DevblocksContext::get($context_data['context'] ?? ''))) {
				
				// Load model objects from the context
				$models = $context_ext->getModelObjects(array_keys($id_counts));
				
				$was_caching_loads = CerberusContexts::setCacheLoads(true);
				
				// These context loads will be cached
				if(is_array($models))
				foreach($models as $model) {
					$labels = $values = []; 
					CerberusContexts::getContext($context_data['context'], $model, $labels, $values, null, true, $skip_meta);
				}
				
				$prefix_key = $context_prefix . '_';
				
				// Load the contexts from the cache
				foreach($dicts as $dict) {
					$dict->get($prefix_key);
				}
				
				// Flush the temporary cache
				CerberusContexts::setCacheLoads($was_caching_loads);
			}
		}
		
		// Bulk load outer dictionary custom fields
		if($token == 'customfields'
			&& ($context_ext_id = $contexts['']['context'] ?? '')
			&& ($context_ext = Extension_DevblocksContext::get($context_ext_id))
		) {
			// Load a full page of custom field values at once
			$field_values = DAO_CustomFieldValue::getValuesByContextIds($context_ext->id, array_column($dicts, 'id'));
			
			if(is_array($field_values)) {
				foreach($dicts as $dict) {
					if(!($dict_id = $dict->get('id')))
						continue;
					
					if(array_key_exists($dict_id, $field_values)) {
						$custom_values = $context_ext->lazyLoadCustomFields(
							$token,
							$context_ext->id,
							$dict_id,
							true,
							$field_values[$dict_id],
							$dict->getDictionary()
						);
						
						$dict->mergeKeys(null, $custom_values);
						$dict->set($token, array_keys($custom_values));
						
					} else {
						$dict->set($token, []);
					}
					
				}
			}
			return;
		}
		
		// Now load the tokens, since we probably already lazy-loaded the contexts
		foreach($dicts as $dict) { /* @var $dict DevblocksDictionaryDelegate */
			$dict->get($token);
		}
	}
};

class _DevblocksTwigExpressionVisitor implements NodeVisitorInterface {
	protected $_tokens = [];
	
	public function enterNode(\Twig\Node\Node $node, \Twig\Environment $env) : \Twig\Node\Node {
		if($node instanceof \Twig\Node\Expression\NameExpression) {
			$this->_tokens[$node->getAttribute('name')] = true;
			
		} elseif($node instanceof \Twig\Node\SetNode) {
			$this->_tokens[$node->getAttribute('name')] = true;
			
		}
		return $node;
	}
	
	public function leaveNode(\Twig\Node\Node $node, \Twig\Environment $env) : \Twig\Node\Node  {
		return $node;
	}
	
	function getPriority() {
		return 0;
	}
	
	function getFoundTokens() {
		return array_keys($this->_tokens);
	}
};

/**
 * The node a bare {{ foo }} read compiles to once swapped in by
 * _DevblocksUndefinedVariableNodeVisitor.
 *
 * Its compile() emits a dictionary fallback for both value reads and the
 * `is defined` test, resolving the name from $context first and then from the
 * environment's getUndefinedVariable() callback (the DevblocksDictionaryDelegate).
 *
 * This deliberately ignores the `always_defined` / `ignore_strict_check`
 * attributes and always emits the lazy fallback form. The template builder runs
 * with strict_variables disabled, so this matches Twig's non-strict behavior --
 * and being independent of `always_defined` is what keeps new operator nodes
 * (e.g. `?:` / `??`) from routing bare names around the fallback.
 */
class _DevblocksContextVariable extends \Twig\Node\Expression\Variable\ContextVariable {
	private $_specialVars = ['_self', '_context', '_charset'];

	public function compile(\Twig\Compiler $compiler): void {
		$name = $this->getAttribute('name');

		// Let Twig compile special vars (_self/_context/_charset) natively
		if(in_array($name, $this->_specialVars, true)) {
			parent::compile($compiler);
			return;
		}

		$compiler->addDebugInfo($this);

		if($this->isDefinedTestEnabled()) {
			// {{ name is defined }} -- true if present in context OR resolvable from the dictionary
			$compiler
				->raw('(array_key_exists(')
				->string($name)
				->raw(', $context) || !is_null($this->env->getUndefinedVariable(')
				->string($name)
				->raw(')))')
			;
		} else {
			// bare read -- context first, then lazy dictionary fallback
			$compiler
				->raw('($context[')
				->string($name)
				->raw('] ?? $this->env->getUndefinedVariable(')
				->string($name)
				->raw('))')
			;
		}
	}
};

/**
 * Rewrites bare-name read nodes ({{ foo }}) to _DevblocksContextVariable so they
 * resolve lazily from the dictionary delegate. Runs after the optimizer/escaper.
 *
 * Assignment targets ({% set %}/for) are AssignNameExpression (a ContextVariable
 * subclass) and are excluded; loop/macro vars (TempNameExpression-based) are not
 * ContextVariable instances, so they're excluded already.
 */
class _DevblocksUndefinedVariableNodeVisitor implements NodeVisitorInterface {
	public function enterNode(\Twig\Node\Node $node, \Twig\Environment $env): \Twig\Node\Node {
		return $node;
	}

	public function leaveNode(\Twig\Node\Node $node, \Twig\Environment $env): ?\Twig\Node\Node {
		if($node instanceof \Twig\Node\Expression\Variable\ContextVariable
			&& !$node instanceof \Twig\Node\Expression\AssignNameExpression
			&& !$node instanceof _DevblocksContextVariable
			&& !in_array($node->getAttribute('name'), ['_self', '_context', '_charset'], true)
		) {
			$new = new _DevblocksContextVariable($node->getAttribute('name'), $node->getTemplateLine());

			if($node->hasAttribute('ignore_strict_check'))
				$new->setAttribute('ignore_strict_check', $node->getAttribute('ignore_strict_check'));

			if($node->isDefinedTestEnabled())
				$new->enableDefinedTest();

			return $new;
		}

		return $node;
	}

	public function getPriority(): int {
		return -1;
	}
};

class _DevblocksTwigExtensions extends \Twig\Extension\AbstractExtension {
	public function getName() {
		return 'devblocks_twig';
	}
	
	public function getFunctions() {
		return array(
			new \Twig\TwigFunction('array_column', [$this, 'function_array_column']),
			new \Twig\TwigFunction('array_combine', [$this, 'function_array_combine']),
			new \Twig\TwigFunction('array_count_values', [$this, 'function_array_count_values']),
			new \Twig\TwigFunction('array_diff', [$this, 'function_array_diff']),
			new \Twig\TwigFunction('array_extract_keys', [$this, 'function_array_extract_keys']),
			new \Twig\TwigFunction('array_fill_keys', [$this, 'function_array_fill_keys']),
			new \Twig\TwigFunction('array_intersect', [$this, 'function_array_intersect']),
			new \Twig\TwigFunction('array_matches', [$this, 'function_array_matches']),
			new \Twig\TwigFunction('array_sort_keys', [$this, 'function_array_sort_keys']),
			new \Twig\TwigFunction('array_sum', [$this, 'function_array_sum']),
			new \Twig\TwigFunction('array_unique', [$this, 'function_array_unique']),
			new \Twig\TwigFunction('array_values', [$this, 'function_array_values']),
			new \Twig\TwigFunction('cerb_automation', [$this, 'function_cerb_automation']),
			new \Twig\TwigFunction('cerb_avatar_image', [$this, 'function_cerb_avatar_image']),
			new \Twig\TwigFunction('cerb_avatar_url', [$this, 'function_cerb_avatar_url']),
			new \Twig\TwigFunction('cerb_calendar_get_relative_date', [$this, 'function_cerb_calendar_get_relative_date']),
			new \Twig\TwigFunction('cerb_calendar_time_elapsed', [$this, 'function_cerb_calendar_time_elapsed']),
			new \Twig\TwigFunction('cerb_current_worker', [$this, 'function_cerb_current_worker']),
			new \Twig\TwigFunction('cerb_extract_uris', [$this, 'function_cerb_extract_uris']),
			new \Twig\TwigFunction('cerb_extract_mentions', [$this, 'function_cerb_extract_mentions']),
			new \Twig\TwigFunction('cerb_file_url', [$this, 'function_cerb_file_url']),
			new \Twig\TwigFunction('cerb_has_priv', [$this, 'function_cerb_has_priv']),
			new \Twig\TwigFunction('cerb_placeholders_list', [$this, 'function_cerb_placeholders_list'], ['needs_environment' => true]),
			new \Twig\TwigFunction('cerb_plugin_enabled', [$this, 'function_cerb_plugin_enabled']),
			new \Twig\TwigFunction('cerb_file_downloadable', [$this, 'function_cerb_file_downloadable']),
			new \Twig\TwigFunction('cerb_record_readable', [$this, 'function_cerb_record_readable']),
			new \Twig\TwigFunction('cerb_record_writeable', [$this, 'function_cerb_record_writeable']),
			new \Twig\TwigFunction('cerb_workflow_config', [$this, 'function_cerb_workflow_config']),
			new \Twig\TwigFunction('cerb_workflow_resources', [$this, 'function_cerb_workflow_resources']),
			new \Twig\TwigFunction('cerb_url', [$this, 'function_cerb_url']),
			new \Twig\TwigFunction('clamp_float', [$this, 'function_clamp_float']),
			new \Twig\TwigFunction('clamp_int', [$this, 'function_clamp_int']),
			new \Twig\TwigFunction('date_lerp', [$this, 'function_date_lerp']),
			new \Twig\TwigFunction('dict_set', [$this, 'function_dict_set']),
			new \Twig\TwigFunction('dict_unset', [$this, 'function_dict_unset']),
			new \Twig\TwigFunction('dns_get_record', [$this, 'function_dns_get_record']),
			new \Twig\TwigFunction('dns_host_by_ip', [$this, 'function_dns_host_by_ip']),
			new \Twig\TwigFunction('json_decode', [$this, 'function_json_decode']),
			new \Twig\TwigFunction('jsonpath_set', [$this, 'function_jsonpath_set']),
			new \Twig\TwigFunction('kata_parse', [$this, 'function_kata_parse']),
			new \Twig\TwigFunction('placeholders_list', [$this, 'function_cerb_placeholders_list'], ['needs_environment' => true]),
			new \Twig\TwigFunction('random_string', [$this, 'function_random_string']),
			new \Twig\TwigFunction('uuid', [$this, 'function_uuid']),
			new \Twig\TwigFunction('regexp_match_all', [$this, 'function_regexp_match_all']),
			new \Twig\TwigFunction('shuffle', [$this, 'function_shuffle']),
			new \Twig\TwigFunction('validate_email', [$this, 'function_validate_email']),
			new \Twig\TwigFunction('validate_number', [$this, 'function_validate_number']),
			new \Twig\TwigFunction('vobject_parse', [$this, 'function_vobject_parse']),
			new \Twig\TwigFunction('xml_attr', [$this, 'function_xml_attr']),
			new \Twig\TwigFunction('xml_attrs', [$this, 'function_xml_attrs']),
			new \Twig\TwigFunction('xml_decode', [$this, 'function_xml_decode']),
			new \Twig\TwigFunction('xml_encode', [$this, 'function_xml_encode']),
			new \Twig\TwigFunction('xml_tag', [$this, 'function_xml_tag']),
			new \Twig\TwigFunction('xml_xpath_ns', [$this, 'function_xml_xpath_ns']),
			new \Twig\TwigFunction('xml_xpath_remove', [$this, 'function_xml_xpath_remove']),
			new \Twig\TwigFunction('xml_xpath', [$this, 'function_xml_xpath']),
		);
	}
	
	function function_array_column($array, $column_key, $index_key=null) {
		if(!is_array($array) || !is_string($column_key))
			return [];
		
		return array_column($array, $column_key, $index_key);
	}
	
	function function_array_combine($keys, $values) {
		if(!is_array($keys) || !is_array($values))
			return [];
		
		return array_combine($keys, $values);
	}
	
	function function_array_count_values($values) {
		if(!is_array($values))
			return [];
		
		return array_count_values($values);
	}
	
	function function_array_matches($array, $patterns) {
		return DevblocksPlatform::services()->string()->arrayMatches($array, $patterns);
	}
	
	function function_array_diff($arr1, $arr2) {
		if(!is_array($arr1) && is_null($arr1))
			$arr1 = [];
		
		if(!is_array($arr2) && is_null($arr2))
			$arr2 = [];
		
		if(!is_array($arr1) || !is_array($arr2))
			return [];
		
		return array_diff($arr1, $arr2);
	}
	
	function function_array_extract_keys($array, $keys) {
		if(!is_array($array) || !is_array($keys))
			return [];
		
		$array = array_map(function($row) use ($keys) {
			if (is_array($row)) {
				true;
			} else if (is_object($row)) {
				$row = DevblocksPlatform::objectToArray($row);
			} else if (is_string($row) || is_numeric($row)) {
				$row = [$row];
			} else {
				$row = [];
			}
			
			$result = [];
			
			foreach($keys as $k) {
				$result[$k] = $row[$k] ?? null;
			}
			
			return $result;
		}, $array);
		
		return $array;
	}
	
	function function_array_fill_keys($keys, $value=null) {
		if(!is_array($keys))
			$keys = [];
		
		return array_fill_keys($keys, $value);
	}
	
	function function_array_intersect($arr1, $arr2) {
		if(!is_array($arr1) && is_null($arr1))
			$arr1 = [];
		
		if(!is_array($arr2) && is_null($arr2))
			$arr2 = [];

		if(!is_array($arr1) || !is_array($arr2))
			return;
		
		return array_intersect($arr1, $arr2);
	}
	
	function function_array_sort_keys($arr) {
		if(!is_array($arr))
			return;
		
		ksort($arr);
		
		return $arr;
	}
	
	function function_array_sum($arr) {
		if(!is_array($arr))
			return false;
		
		return array_sum($arr);
	}
	
	function function_array_unique($arr) {
		if(!is_array($arr))
			return;
		
		return array_unique($arr);
	}
	
	function function_array_values($arr) {
		if(!is_array($arr))
			return;
		
		return array_values($arr);
	}
	
	function function_cerb_calendar_get_relative_date($calendar, $rel_date, $now=null) {
		return DevblocksCalendarHelper::getRelativeDateUsingCalendar($calendar, $rel_date, $now);
	}
	
	function function_cerb_calendar_time_elapsed($calendar, $date_from, $date_to) {
		if(!is_numeric($calendar) || !($calendar = DAO_Calendar::get($calendar)))
			return false;
		
		/** @var $calendar Model_Calendar */
		
		if(empty($date_from) || (!is_numeric($date_from) && !(@$date_from = strtotime($date_from))))
			$date_from = 0;
		
		if(empty($date_to) || (!is_numeric($date_to) && !(@$date_to = strtotime($date_to))))
			$date_to = 0;
		
		$calendar_events = $calendar->getEvents($date_from, $date_to);
		$availability = $calendar->computeAvailability($date_from, $date_to, $calendar_events);
		
		$mins = $availability->getMinutes();
		return strlen(str_replace('0', '', $mins)) * 60;
	}
	
	function function_cerb_current_worker(mixed $expand=[]) {
		if(!($current_worker = CerberusApplication::getActiveWorker()))
			return [];
		
		if(is_string($expand))
			$expand = DevblocksPlatform::parseCsvString($expand);
		
		if(!is_array($expand))
			$expand = [];
		
		if(!($dict = DevblocksDictionaryDelegate::getDictionaryFromModel($current_worker, Context_Worker::ID, $expand)))
			return [];
		
		return $dict;
	}
	
	function function_cerb_has_priv($priv, $actor_context=null, $actor_id=null) {
		if(is_null($actor_context) && is_null($actor_context)) {
			$active_worker = CerberusApplication::getActiveWorker();
			return $active_worker->hasPriv($priv);
		}
		
		if(false == ($context_ext = Extension_DevblocksContext::getByAlias($actor_context, true)))
		if(false == ($context_ext = Extension_DevblocksContext::get($actor_context)))
			return false;
		
		if(!($context_ext instanceof Context_Worker))
			return false;
		
		if(false == ($worker = DAO_Worker::get($actor_id)))
			return false;
		
		return $worker->hasPriv($priv);
	}
	
	function function_cerb_file_downloadable($file_id, $actor_context=null, $actor_context_id=null) {
		if(is_null($actor_context) && is_null($actor_context_id)) {
			$actor = CerberusApplication::getActiveWorker();
		} else {
			$actor = [$actor_context, $actor_context_id];
		}
		
		if(!is_numeric($file_id) || !$file_id)
			return false;
		
		return (bool) Context_Attachment::isDownloadableByActor(intval($file_id), $actor);
	}
	
	function function_cerb_record_readable($record_context, $record_id, $actor_context=null, $actor_context_id=null) {
		if(is_null($actor_context) && is_null($actor_context)) {
			$actor = CerberusApplication::getActiveWorker();
		} else {
			$actor = [$actor_context, $actor_context_id];
		}
		
		return CerberusContexts::isReadableByActor($record_context, $record_id, $actor);
	}
	
	function function_cerb_record_writeable($record_context, $record_id, $actor_context=null, $actor_context_id=null) {
		if(is_null($actor_context) && is_null($actor_context)) {
			$actor = CerberusApplication::getActiveWorker();
		} else {
			$actor = [$actor_context, $actor_context_id];
		}
		
		return CerberusContexts::isWriteableByActor($record_context, $record_id, $actor);
	}
	
	function function_cerb_automation($uri, $inputs) {
		$automator = DevblocksPlatform::services()->automation();
		
		if(false == ($automation = DAO_Automation::getByUri($uri, [AutomationTrigger_ScriptingFunction::ID])))
			return false;
		
		$initial_state = [
			'inputs' => $inputs,
		];
		
		if(false == ($automation_results = $automator->executeScript($automation, $initial_state, $error))) {
			return [
				'exit_state' => 'error',
				'error' => $error,
			];
		}
		
		return [
			'exit_state' => $automation_results->get('__exit'),
			'return' => $automation_results->get('__return', []),
		];
	}
	
	function function_cerb_avatar_image($context, $id, $updated=0) {
		$url = $this->function_cerb_avatar_url($context, $id, $updated);
		
		return sprintf('<img src="%s" style="height:16px;width:16px;border-radius:16px;vertical-align:middle;">',
			$url
		);
	}
	
	function function_cerb_avatar_url($context, $id, $updated=0) {
		$url_writer = DevblocksPlatform::services()->url();
		
		if(!($context_ext = Extension_DevblocksContext::getByAlias($context, true)))
		if(!($context_ext = Extension_DevblocksContext::get($context)))
			return null;
		
		if(!($aliases = Extension_DevblocksContext::getAliasesForContext($context_ext->manifest)))
			return null;
		
		$type = @$aliases['uri'] ?: $context_ext->manifest->id;
		
		$url = $url_writer->write(sprintf('c=avatars&type=%s&id=%d', rawurlencode($type), $id), true, true);
		
		if($updated)
			$url .= '?v=' . intval($updated);
		
		return $url;
	}
	
	function function_cerb_extract_mentions($text) {
		$workers = CerberusApplication::getWorkersByAtMentionsText($text);
		
		$dicts = DevblocksDictionaryDelegate::getDictionariesFromModels(
			$workers ?: [],
			CerberusContexts::CONTEXT_WORKER
		);
		
		return array_values($dicts);
	}
	
	function function_cerb_extract_uris($html) {
		$filter = new Cerb_HTMLPurifier_URIFilter_Extract();
		
		$template = DevblocksPlatform::purifyHTML($html, false, true, [$filter]);
		
		$results = $filter->flush();
		
		$results['template'] = $template;
		
		return $results;
	}
	
	function function_cerb_file_url($id) {
		$url_writer = DevblocksPlatform::services()->url();
		
		if(!($file = DAO_Attachment::get($id)))
			return null;
		
		return $url_writer->write(sprintf('c=files&id=%d&name=%s', $id, rawurlencode($file->name)), true, true);
	}
	
	function function_cerb_workflow_config($name_or_id, $key=null, $default=null) {
		$cache = DevblocksPlatform::services()->cache();
		$cache_key = sprintf("scripting:workflow:%s:config", $name_or_id);
		
		if(null === ($config = $cache->load($cache_key, local_only: true))) {
			$workflow = null;
			$config = [];

			if (is_numeric($name_or_id)) {
				$workflow = DAO_Workflow::get($name_or_id);
			} elseif (is_string($name_or_id)) {
				$workflow = DAO_Workflow::getByName($name_or_id);
			}
			
			if($workflow)
				$config = $workflow->getConfig();
			
			$cache->save($config, $cache_key, local_only: true);
		}
		
		if ($key)
			return $config[$key] ?? $default;
		
		return $config;
	}
	
	function function_cerb_workflow_resources($name_or_id) {
		$cache = DevblocksPlatform::services()->cache();
		$cache_key = sprintf("scripting:workflow:%s:resources", $name_or_id);
		
		if(null === ($resources = $cache->load($cache_key, local_only: true))) {
			$workflow = null;
			$resources = [];
			
			if (is_numeric($name_or_id)) {
				$workflow = DAO_Workflow::get($name_or_id);
			} elseif (is_string($name_or_id)) {
				$workflow = DAO_Workflow::getByName($name_or_id);
			}
			
			if($workflow)
				$resources = $workflow->getResources();
			
			$cache->save($resources, $cache_key, local_only: true);
		}
		
		return $resources;
	}
	
	function function_cerb_url($url, $full=true, $proxy=true) {
		$url_writer = DevblocksPlatform::services()->url();
		return $url_writer->write($url, $full, $proxy);
	}
	
	// See: https://www.php.net/manual/en/function.dns-get-record.php
	function function_dns_get_record($hostname, $type='any') {
		// Only in automations (administrator-authored), never in worker or visitor templates
		if(!class_exists('_DevblocksAutomationService', false) || !_DevblocksAutomationService::isExecuting())
			return [];
		
		$type = DevblocksPlatform::strLower(strval($type));
		
		$type_map = [
			'a' => DNS_A,
			'aaaa' => DNS_AAAA,
			'caa' => DNS_CAA,
			'cname' => DNS_CNAME,
			'mx' => DNS_MX,
			'ns' => DNS_NS,
			'ptr' => DNS_PTR,
			'soa' => DNS_SOA,
			'srv' => DNS_SRV,
			'txt' => DNS_TXT,
		];
		
		if(!array_key_exists($type, $type_map))
			return [];
		
		$type = $type_map[$type];
		
		return dns_get_record($hostname, $type) ?: [];
	}

	// See: https://www.php.net/manual/en/function.gethostbyaddr.php
	function function_dns_host_by_ip($ip) {
		// Only in automations (like dns_get_record), not templates written by workers or visitors
		if(!class_exists('_DevblocksAutomationService', false) || !_DevblocksAutomationService::isExecuting())
			return '';
		
		return gethostbyaddr($ip) ?: '';
	}
	
	function function_json_decode($str) {
		return json_decode($str, true);
	}
	
	function function_jsonpath_set($var, $path, $val) {
		if(empty($var))
			$var = [];
		
		$parts = explode('.', $path);
		$ptr =& $var;
		
		if(is_array($parts))
		foreach($parts as $part) {
			$is_array_set = false;
		
			if(substr($part,-2) == '[]') {
				$part = rtrim($part, '[]');
				$is_array_set = true;
			}
		
			if(!isset($ptr[$part]))
				$ptr[$part] = [];
			
			if($is_array_set) {
				$ptr =& $ptr[$part][];
				
			} else {
				$ptr =& $ptr[$part];
			}
		}
		
		$ptr = $val;
		
		return $var;
	}
	
	function function_kata_parse($string) {
		if($string instanceof Twig\Markup)
			$string = strval($string);
		
		if(!is_string($string))
			return [];
		
		return DevblocksPlatform::services()->kata()->parse($string);
	}
	
	function function_cerb_placeholders_list(\Twig\Environment $env, $extract=null, $prefix=null) {
		if(!($callback = ($env->getUndefinedVariableCallbacks()[0] ?? null)) || !is_array($callback))
			return [];
		
		if(!($dict = ($callback[0] ?? null)))
			return [];
		
		/* @var $dict DevblocksDictionaryDelegate */
		return $dict->getDictionary($extract, false, $prefix);
	}
	
	function function_cerb_plugin_enabled($string) {
		if($string instanceof Twig\Markup)
			$string = strval($string);
		
		if(!($plugin = DevblocksPlatform::getPlugin($string)))
			return false;
		
		return (int) $plugin->enabled;
	}
	
	function function_random_string($length=8) {
		$length = DevblocksPlatform::intClamp($length, 1, 255);
		return CerberusApplication::generatePassword($length);
	}

	// Generate a fresh UUID — e.g. `set: session_id: {{uuid()}}` to mint a stable LLM session id.
	function function_uuid() {
		return DevblocksPlatform::services()->string()->uuid();
	}
	
	function function_clamp_float($string, $min=PHP_FLOAT_MIN, $max=PHP_FLOAT_MAX) {
		if($string instanceof Twig\Markup)
			$string = strval($string);
		
		if(!is_numeric($string))
			return false;
		
		return DevblocksPlatform::floatClamp($string, $min, $max);
	}
	
	function function_clamp_int($string, $min=PHP_INT_MIN, $max=PHP_INT_MAX) {
		if($string instanceof Twig\Markup)
			$string = strval($string);
		
		if(!is_numeric($string))
			return false;
		
		return DevblocksPlatform::intClamp($string, $min, $max);
	}
	
	function function_date_lerp($date_string, $unit, $step=1, $limit=10000) {
		if($date_string instanceof Twig\Markup)
			$date_string = strval($date_string);
		
		if(!is_string($date_string))
			return false;
		
		if(false == ($dates = DevblocksPlatform::services()->date()->parseDateRange($date_string)))
			return false;
		
		return DevblocksPlatform::dateLerpArray([$dates['from_string'], $dates['to_string']], $unit, $step, $limit);
	}
	
	function function_dict_set($var, $path, $val, $delimiter=null) {
		return DevblocksPlatform::arrayDictSet($var, $path, $val, $delimiter);
	}
	
	function function_dict_unset($var, $path) {
		return DevblocksPlatform::arrayDictUnset($var, $path);
	}
	
	function function_regexp_match_all($pattern, $text, $group = 0) {
		$group = intval($group);
		$matches = [];
		
		@preg_match_all($pattern, $text, $matches, PREG_PATTERN_ORDER);
		
		if(!empty($matches)) {
			
			if(empty($group))
				return $matches;
			
			if(is_array($matches) && isset($matches[$group])) {
				return $matches[$group];
			}
		}
		
		return [];
	}
	
	function function_vobject_parse($text) {
		$vobjects = DevblocksPlatform::services()->vobject();
		$error = null;
		return $vobjects->parse($text, $error);
	}
	
	function function_xml_encode($xml) {
		if(!($xml instanceof SimpleXMLElement))
			return false;
		
		return $xml->asXML();
	}
	
	function function_xml_decode($str, $namespaces=[], $mode=null) {
		switch(DevblocksPlatform::strLower($mode)) {
			case 'html':
				$str = DevblocksPlatform::services()->string()->strip4ByteChars($str);
				$str = '<?xml encoding="UTF-8">' . $str;
				$doc = new DOMDocument();
				$doc->loadHTML($str, LIBXML_NOERROR);
				$xml = simplexml_import_dom($doc);
				break;
				
			default:
				$xml = DevblocksPlatform::parseXml($str);
				break;
		}
		
		if(!($xml instanceof SimpleXMLElement))
			return false;
		
		if(is_array($namespaces))
		foreach($namespaces as $prefix => $ns)
			$xml->registerXPathNamespace($prefix, $ns);
		
		return $xml;
	}
	
	function function_xml_tag($xml) {
		if(!($xml instanceof SimpleXMLElement))
			return false;
		
		return $xml->getName();
	}
	
	function function_xml_attr($xml, $attr, $default=null) {
		if(!($xml instanceof SimpleXMLElement))
			return false;
		
		if(isset($xml[$attr]))
			return $xml[$attr];
		
		return $default;
	}
	
	function function_xml_attrs($xml) {
		if(!($xml instanceof SimpleXMLElement))
			return false;
		
		$attrs = [];
		
		foreach($xml->attributes() as $attr) {
			$attrs[$attr->getName()] = $attr->__toString();
		}

		return $attrs;
	}
	
	function function_xml_xpath_ns($xml, $prefix, $ns) {
		if(!($xml instanceof SimpleXMLElement))
			return false;
		
		$xml->registerXPathNamespace($prefix, $ns);
		
		return $xml;
	}
	
	function function_xml_xpath($xml, $path, $element=null) {
		if(!($xml instanceof SimpleXMLElement))
			return false;
		
		$result = $xml->xpath($path);
		
		if(!is_null($element) && isset($result[$element]))
			return $result[$element];
		
		return $result;
	}
	
	function function_xml_xpath_remove($xml, $path) {
		if(!($xml instanceof SimpleXMLElement))
			return false;

		$nodes_to_remove = $xml->xpath($path);
		
		foreach($nodes_to_remove as $node_to_remove) {
			$parent = $node_to_remove->xpath('..')[0];
			
			foreach($parent->children() as $child) {
				if($child->asXML() == $node_to_remove->asXML()) {
					unset($child[0]);
					break;
				}
			}
		}
		
		return $xml;
	}
	
	function function_shuffle($array) {
		if(!is_array($array))
			return false;
		
		shuffle($array);
		
		return $array;
	}
	
	function function_validate_email($string) {
		if(!is_string($string))
			return false;
		
		if(!stripos($string, '@'))
			return false;
		
		if(false == ($addresses = CerberusMail::parseRfcAddresses($string)))
			return false;
		
		if(!is_array($addresses) || 1 != count($addresses))
			return false;
		
		return true;
	}
	
	function function_validate_number($number) {
		if(!is_numeric($number))
			return false;
		
		return true;
	}
	
	public function getFilters() {
		return array(
			new \Twig\TwigFilter('alphanum', [$this, 'filter_alphanum']),
			new \Twig\TwigFilter('append', [$this, 'filter_append']),
			new \Twig\TwigFilter('base_convert', [$this, 'filter_base_convert']),
			new \Twig\TwigFilter('base64_encode', [$this, 'filter_base64_encode']),
			new \Twig\TwigFilter('base64_decode', [$this, 'filter_base64_decode']),
			new \Twig\TwigFilter('base64url_encode', [$this, 'filter_base64url_encode']),
			new \Twig\TwigFilter('base64url_decode', [$this, 'filter_base64url_decode']),
			new \Twig\TwigFilter('bin2hex', [$this, 'filter_bin2hex']),
			new \Twig\TwigFilter('bytes_pretty', [$this, 'filter_bytes_pretty']),
			new \Twig\TwigFilter('cerb_translate', [$this, 'filter_cerb_translate']),
			new \Twig\TwigFilter('context_alias', [$this, 'filter_context_alias']),
			new \Twig\TwigFilter('context_name', [$this, 'filter_context_name']),
			new \Twig\TwigFilter('csv', [$this, 'filter_csv']),
			new \Twig\TwigFilter('date_pretty', [$this, 'filter_date_pretty']),
			new \Twig\TwigFilter('hash', [$this, 'filter_hash']),
			new \Twig\TwigFilter('hash_hmac', [$this, 'filter_hash_hmac']),
			new \Twig\TwigFilter('hex2bin', [$this, 'filter_hex2bin']),
			new \Twig\TwigFilter('html_to_text', [$this, 'filter_html_to_text']),
			new \Twig\TwigFilter('image_info', [$this, 'filter_image_info']),
			new \Twig\TwigFilter('indent', [$this, 'filter_indent']),
			new \Twig\TwigFilter('json_pretty', [$this, 'filter_json_pretty']),
			new \Twig\TwigFilter('kata_encode', [$this, 'filter_kata_encode']),
			new \Twig\TwigFilter('markdown_to_html', [$this, 'filter_markdown_to_html']),
			new \Twig\TwigFilter('md5', [$this, 'filter_md5']),
			new \Twig\TwigFilter('number_pretty', [$this, 'filter_number_pretty']),
			new \Twig\TwigFilter('parse_csv', [$this, 'filter_parse_csv']),
			new \Twig\TwigFilter('parse_emails', [$this, 'filter_parse_emails']),
			new \Twig\TwigFilter('parse_url', [$this, 'filter_parse_url']),
			new \Twig\TwigFilter('parse_user_agent', [$this, 'filter_parse_user_agent']),
			new \Twig\TwigFilter('permalink', [$this, 'filter_permalink']),
			new \Twig\TwigFilter('qp_decode', [$this, 'filter_qp_decode']),
			new \Twig\TwigFilter('qp_encode', [$this, 'filter_qp_encode']),
			new \Twig\TwigFilter('quote', [$this, 'filter_quote']),
			new \Twig\TwigFilter('regexp', [$this, 'filter_regexp']),
			new \Twig\TwigFilter('repeat', [$this, 'filter_repeat']),
			new \Twig\TwigFilter('secs_pretty', [$this, 'filter_secs_pretty']),
			new \Twig\TwigFilter('sha1', [$this, 'filter_sha1']),
			new \Twig\TwigFilter('split_crlf', [$this, 'filter_split_crlf']),
			new \Twig\TwigFilter('split_csv', [$this, 'filter_split_csv']),
			new \Twig\TwigFilter('stat', [$this, 'filter_stat']),
			new \Twig\TwigFilter('str_pos', [$this, 'filter_str_pos']),
			new \Twig\TwigFilter('str_sub', [$this, 'filter_str_sub']),
			new \Twig\TwigFilter('strip_data_uris', [$this, 'filter_strip_data_uris']),
			new \Twig\TwigFilter('strip_lines', [$this, 'filter_strip_lines']),
			new \Twig\TwigFilter('strip_pem_blocks', [$this, 'filter_strip_pem_blocks']),
			new \Twig\TwigFilter('strip_url_querystrings', [$this, 'filter_strip_url_querystrings']),
			new \Twig\TwigFilter('tokenize', [$this, 'filter_tokenize']),
			new \Twig\TwigFilter('truncate', [$this, 'filter_truncate']),
			new \Twig\TwigFilter('unescape', [$this, 'filter_unescape']),
			new \Twig\TwigFilter('url_decode', [$this, 'filter_url_decode']),
			new \Twig\TwigFilter('values', [$this, 'filter_values']),
			new \Twig\TwigFilter('xml_encode', [$this, 'filter_xml_encode']),
		);
	}
	
	function filter_alphanum($string, $also='', $replace='') {
		if($string instanceof Twig\Markup)
			$string = strval($string);
		
		if(!is_string($string))
			return '';
		
		return DevblocksPlatform::strAlphaNum($string, $also, $replace);
	}
	
	function filter_append($string, $suffix, $delimiter='', $trim=null) {
		if($string instanceof Twig\Markup)
			$string = strval($string);
		
		if(is_null($string))
			$string = '';
		
		if(!is_string($string) || !is_string($suffix))
			return '';
		
		if(is_null($trim))
			$trim = $delimiter;
		
		$string = rtrim($string, $trim);
		
		return $string . ($string ? $delimiter : '') . $suffix;
	}
	
	function filter_base_convert($string, $base_from, $base_to) {
		if($string instanceof Twig\Markup)
			$string = strval($string);
		
		if(!is_string($string) && !is_numeric($string))
			return '';
		
		if(!is_numeric($base_from) || !is_numeric($base_to))
			return '';
		
		return base_convert($string, $base_from, $base_to);
	}
	
	function filter_base64_encode($string) {
		if($string instanceof Twig\Markup)
			$string = strval($string);
		
		if(!is_string($string))
			return '';
		
		return base64_encode($string);
	}
	
	function filter_base64_decode($string) {
		if($string instanceof Twig\Markup)
			$string = strval($string);
		
		if(!is_string($string))
			return '';
		
		return base64_decode($string);
	}
	
	function filter_base64url_encode($string) {
		if($string instanceof Twig\Markup)
			$string = strval($string);
		
		if(!is_string($string))
			return '';
		
		return DevblocksPlatform::services()->string()->base64UrlEncode($string);
	}
	
	function filter_base64url_decode($string) {
		if($string instanceof Twig\Markup)
			$string = strval($string);
		
		if(!is_string($string))
			return '';
		
		return DevblocksPlatform::services()->string()->base64UrlDecode($string);
	}
	
	function filter_bin2hex($string) {
		if($string instanceof Twig\Markup)
			$string = strval($string);
		
		if(!is_string($string))
			return '';
		
		return bin2hex($string);
	}
	
	function filter_bytes_pretty($string, $precision='0') {
		if($string instanceof Twig\Markup)
			$string = strval($string);
		
		if(!is_string($string) && !is_numeric($string))
			return '';
		
		return DevblocksPlatform::strPrettyBytes($string, $precision);
	}
	
	function filter_cerb_translate($string) {
		if($string instanceof Twig\Markup)
			$string = strval($string);
		
		return DevblocksPlatform::translate($string);
	}
	
	function filter_context_alias($string) {
		if($string instanceof Twig\Markup)
			$string = strval($string);
		
		return $this->filter_context_name($string, 'uri');
	}
	
	function filter_context_name($string, $type='plural') {
		if($string instanceof Twig\Markup)
			$string = strval($string);
		
		return CerberusContexts::getContextName($string, $type);
	}
	
	function filter_csv($array) {
		if (!is_array($array))
			return null;
		
		$fp = fopen('php://temp/maxmemory:5242880', 'rw');
		
		if(!$fp)
			return null;
		
		foreach ($array as $row) {
			if(is_object($row))
				$row = DevblocksPlatform::objectToArray($row);
			
			if(!is_array($row))
				continue;
		
			fputcsv($fp, $row, escape:'');
		}
		
		rewind($fp);
		
		$results = stream_get_contents($fp);
		
		fclose($fp);
		
		return $results;
	}
	
	function filter_date_pretty($string, $is_delta=false) {
		if($string instanceof Twig\Markup)
			$string = strval($string);
		
		if(!is_string($string) && !is_numeric($string))
			return '';
		
		return DevblocksPlatform::strPrettyTime($string, $is_delta);
	}
	
	function filter_hash($string, $algo='sha256', $raw=false) {
		if($string instanceof Twig\Markup)
			$string = strval($string);
		
		if(!is_string($string) 
			|| !is_string($algo)
			|| empty($string)
			)
			return '';
			
		if(!in_array($algo, [
			'crc32',
			'md5',
			'murmur3a',
			'murmur3c',
			'murmur3f',
			'sha1',
			'sha256',
			'sha512/224',
			'sha512/256',
			'sha512',
			'sha3-224',
			'sha3-256',
			'sha3-384',
			'sha3-512',
			'whirlpool',
			'xxh32',
			'xxh64',
			'xxh3',
			'xxh128',
		]))
			return '';
		
		if(!($hash = hash($algo, $string, $raw)))
			return '';
		
		return $hash;
	}
	
	function filter_hash_hmac($string, $key='', $algo='sha256', $raw=false) {
		if($string instanceof Twig\Markup)
			$string = strval($string);
		
		if(!is_string($string)
			|| !is_string($key)
			|| !is_string($algo)
			|| empty($string)
			)
			return '';
			
		if(!($hash = hash_hmac($algo, $string, $key, $raw)))
			return '';
		
		return $hash;
	}
	
	function filter_hex2bin($string) {
		if($string instanceof Twig\Markup)
			$string = strval($string);
		
		if(!is_string($string) || '' === $string)
			return '';
		
		// hex2bin() warns and returns false on odd-length or non-hex input
		if(0 !== strlen($string) % 2 || !ctype_xdigit($string))
			return '';
		
		return hex2bin($string);
	}
	
	function filter_html_to_text($string, $truncate=50_000) {
		if($string instanceof Twig\Markup)
			$string = strval($string);

		if(!is_string($string))
			return '';
		
		return DevblocksPlatform::services()->string()->htmlToText($string, $truncate);
	}
	
	function filter_image_info($image_bytes) {
		$image_info = [];
		
		try {
			if(DevblocksPlatform::strStartsWith($image_bytes, 'data:')) {
				if(false === ($pos = stripos($image_bytes, ';base64,')))
					throw new Exception_DevblocksValidationError("No base64 encoded image data.");
				
				$image_bytes = substr($image_bytes, $pos + 8);
				
				if(false == ($image_bytes = base64_decode($image_bytes)))
					throw new Exception_DevblocksValidationError("Failed to base64 decode image bytes.");
			}
				
			if(false == (@$size_data = getimagesizefromstring($image_bytes)))
				throw new Exception_DevblocksValidationError("Failed to determine image dimensions.");
			
			$image_info['width'] = $size_data[0];
			$image_info['height'] = $size_data[1];
			
			if(array_key_exists('2', $size_data))
				$image_info['channels'] = $size_data[2];
			
			if(array_key_exists('bits', $size_data))
				$image_info['bits'] = $size_data['bits'];
			
			if(array_key_exists('mime', $size_data))
				$image_info['type'] = $size_data['mime'];
			
		} catch (Exception_DevblocksValidationError $e) {
			return [
				'_error' => $e->getMessage()
			];
		}
		
		return $image_info;
	}
	
	function filter_indent($string, $marker='', $from_line=0) {
		if($string instanceof Twig\Markup)
			$string = strval($string);
		
		if(!is_string($string)
			|| empty($string)
			)
			return '';
		
		$from_line = intval($from_line);
			
		return DevblocksPlatform::services()->string()->indentWith($string, $marker, $from_line);
	}
	
	function filter_json_pretty($string) {
		if($string instanceof Twig\Markup)
			$string = strval($string);
		
		if(!is_string($string))
			return '';
		
		return DevblocksPlatform::strFormatJson($string);
	}
	
	function filter_kata_encode($array) {
		if (!is_array($array))
			return null;
		
		return DevblocksPlatform::services()->kata()->emit($array);
	}
	
	function filter_markdown_to_html($string, $is_untrusted=true) {
		if($string instanceof Twig\Markup)
			$string = strval($string);
		
		$string = strval($string);
		return DevblocksPlatform::parseMarkdown($string, $is_untrusted);
	}
	
	function filter_md5($string) {
		if($string instanceof Twig\Markup)
			$string = strval($string);
		
		if(!is_string($string))
			return '';
		
		return md5($string);
	}
	
	function filter_number_pretty($string, $precision=0) {
		if($string instanceof Twig\Markup)
			$string = strval($string);
		
		if(!is_numeric($string))
			return '';
		
		return DevblocksPlatform::strPrettyNumber($string, $precision);
	}
	
	function filter_parse_csv($string, $separator=',', $enclosure='"', $escape='') {
		if($string instanceof Twig\Markup)
			$string = strval($string);
		
		if(!is_string($string))
			return [];
		
		$lines = [];
		
		$fp = fopen('php://temp/maxmemory:5242880', 'rw');
		
		fwrite($fp, $string);
		
		unset($string);
		
		fseek($fp, 0);
		
		while(!feof($fp)) {
			$lines[] = fgetcsv($fp, 0, $separator, $enclosure, $escape);
		}
		
		fclose($fp);
		
		return $lines;
	}
	
	function filter_parse_emails($string) {
		if($string instanceof Twig\Markup)
			$string = strval($string);
		
		if(!is_string($string))
			return '';
		
		return CerberusMail::parseRfcAddresses($string);
	}
	
	function filter_parse_url($string) {
		if($string instanceof Twig\Markup)
			$string = strval($string);
		
		if(!is_string($string))
			return [];
		
		if(!($url_parts = parse_url($string)))
			return [];
		
		return $url_parts;
	}
	
	function filter_parse_user_agent($string) {
		if($string instanceof Twig\Markup)
			$string = strval($string);
		
		if(!is_string($string))
			return [];
		
		try {
			if(false != ($user_agent = \donatj\UserAgent\parse_user_agent($string))) {
				return $user_agent;
			}
		} catch(Exception $e) {}
		
		return [];
	}
	
	function filter_permalink($string, $spaces_as='-') {
		if($string instanceof Twig\Markup)
			$string = strval($string);
		
		if(!is_string($string))
			return '';
		
		return DevblocksPlatform::strToPermalink($string, $spaces_as);
	}
	
	function filter_qp_decode($string) {
		if($string instanceof Twig\Markup)
			$string = strval($string);
		
		if(!is_string($string))
			return '';
		
		return Horde_Mime_QuotedPrintable::decode($string);
	}
	
	function filter_qp_encode($string, $wrap_to=76) {
		if($string instanceof Twig\Markup)
			$string = strval($string);
		
		if(!is_string($string))
			return '';
		
		return Horde_Mime_QuotedPrintable::encode($string, "\n", $wrap_to);
	}
	
	function filter_quote($string, $wrap_to=76) {
		if($string instanceof Twig\Markup)
			$string = strval($string);
		
		if(!is_string($string))
			return '';
		
		$lines = DevblocksPlatform::parseCrlfString(trim($string), true, false);
		
		array_walk($lines, function(&$line) {
			$line = '> ' . $line;
		});
		
		return _DevblocksTemplateManager::modifier_devblocks_email_quote(implode(PHP_EOL, $lines), $wrap_to);
	}

	function filter_regexp($string, $pattern, $group = 0) {
		if($string instanceof Twig\Markup)
			$string = strval($string);
		
		if(!is_string($string))
			return '';
		
		$matches = [];
		@preg_match($pattern, $string, $matches);
		
		$string = '';
		
		if(is_array($matches) && isset($matches[$group])) {
			$string = $matches[$group];
		}
		
		return $string;
	}
	
	function filter_repeat($string, $times) : string {
		if($string instanceof Twig\Markup)
			$string = strval($string);
		
		if(!is_string($string))
			return '';
		
		return str_repeat($string, $times);
	}
	
	function filter_secs_pretty($string, $precision=0) {
		if($string instanceof Twig\Markup)
			$string = strval($string);
		
		if(!is_numeric($string))
			return '';
		
		return DevblocksPlatform::strSecsToString($string, $precision);
	}
	
	function filter_sha1($string) {
		if($string instanceof Twig\Markup)
			$string = strval($string);
		
		if(!is_string($string))
			return '';
		
		return sha1($string);
	}
	
	function filter_split_crlf($string, $keep_blanks=false, $trim_lines=true) {
		if($string instanceof Twig\Markup)
			$string = strval($string);
		
		if(!is_string($string))
			return '';
		
		return DevblocksPlatform::parseCrlfString($string, $keep_blanks, $trim_lines);
	}
	
	function filter_split_csv($string) {
		if($string instanceof Twig\Markup)
			$string = strval($string);
		
		if(!is_string($string))
			return '';
		
		return DevblocksPlatform::parseCsvString($string);
	}
	
	function filter_stat($array, ?string $measure=null, $decimals=2) {
		$stats = DevblocksPlatform::services()->stats();
		
		if (!is_array($array))
			return null;
		
		$measure = DevblocksPlatform::strLower($measure);
		
		$n = match($measure) {
			'count' => $stats->count($array),
			'max' => $stats->max($array),
			'mean' => $stats->mean($array),
			'median' => $stats->median($array),
			'min' => $stats->min($array),
			'mode' => $stats->mode($array),
			'stdevp' => $stats->stdevp($array),
			'stdevs' => $stats->stdevs($array),
			'sum' => $stats->sum($array),
			'varp' => $stats->varp($array),
			'vars' => $stats->vars($array),
			default => null,
		};
		
		if(is_numeric($n))
			$n = round($n, $decimals);
		
		return $n;
	}
	
	function filter_str_pos($haystack, $needle, $offset=0, $ignoreCase=false) {
		if($haystack instanceof Twig\Markup)
			$haystack = strval($haystack);
		
		if(!is_string($haystack) || !is_string($needle) || !is_int($offset) || !is_bool($ignoreCase))
			return false;
		
		if($ignoreCase) {
			$pos = stripos($haystack, $needle, $offset);
			return false === $pos ? -1 : $pos;
		} else {
			$pos = strpos($haystack, $needle, $offset);
			return false === $pos ? -1 : $pos;
		}
	}
	
	function filter_str_sub($string, $from, $to) {
		if($string instanceof Twig\Markup)
			$string = strval($string);
		
		if(!is_string($string) || !is_int($from) || !is_int($to))
			return false;
		
		return substr($string, $from, $to-$from);
	}
	
	function filter_strip_data_uris($string) {
		$search = DevblocksPlatform::services()->search();
		
		if($string instanceof Twig\Markup)
			$string = strval($string);
		
		if(!is_string($string))
			return '';
		
		if(str_contains($string, 'data:'))
			$string = $search->stripDataUris($string);
		
		return $string;
	}
	
	
	function filter_strip_lines($string, $prefixes) {
		if($string instanceof Twig\Markup)
			$string = strval($string);
		
		if(!is_string($string))
			return '';
		
		$lines = DevblocksPlatform::parseCrlfString($string, true, false);
		
		foreach($lines as $idx => $line) {
			if(DevblocksPlatform::strStartsWith($line, $prefixes))
				unset($lines[$idx]);
		}
		
		return implode("\r\n", $lines);
	}
	
	function filter_strip_pem_blocks($string) {
		$search = DevblocksPlatform::services()->search();
		
		if($string instanceof Twig\Markup)
			$string = strval($string);
		
		if(!is_string($string))
			return '';
		
		if(str_contains($string, '-----BEGIN'))
			$string = $search->stripPemContentBlocks($string);
		
		return $string;
	}
	
	function filter_strip_url_querystrings($string) {
		$search = DevblocksPlatform::services()->search();
		
		if($string instanceof Twig\Markup)
			$string = strval($string);
		
		if(!is_string($string))
			return '';
		
		return $search->sanitizeTextUrlQueryStrings($string);
	}
	
	function filter_tokenize($string) {
		if($string instanceof Twig\Markup)
			$string = strval($string);
		
		if(!is_string($string))
			return '';
		
		$text = mb_ereg_replace("[^[:alnum:]]", ' ', mb_convert_case($string, MB_CASE_LOWER));
		$words = explode(' ', mb_ereg_replace('\s+', ' ', $text));
		return array_values(array_diff($words, ['']));
	}
	
	function filter_truncate($value, $length = 30, $separator = '...') {
		if($value instanceof Twig\Markup)
			$value = strval($value);
		
		return DevblocksPlatform::services()->string()->truncate($value, $length, $separator);
	}
	
	function filter_unescape($string, $mode='html', $flags=null) {
		if(!is_string($string))
			$string = strval($string);
		
		return html_entity_decode($string, ENT_HTML401 | ENT_QUOTES); // $flags, LANG_CHARSET_CODE
	}
	
	function filter_url_decode($string, $as='') {
		if($string instanceof Twig\Markup)
			$string = strval($string);
		
		if(!is_string($string))
			return '';
		
		switch(DevblocksPlatform::strLower($as)) {
			case 'json':
				$array = DevblocksPlatform::strParseQueryString($string);
				return json_encode($array);
			
			default:
				return rawurldecode($string);
		}
	}
	
	function filter_values($array) : array {
		if(!array($array))
			return [];
		
		return array_values($array);
	}
	
	function filter_xml_encode($array, $format=false) : string {
		if(!array($array))
			return '';
		
		$arrayToXml = function(array $data, DOMDocument $doc, ?DOMNode $parent = null) use (&$arrayToXml) : void {
			foreach($data as $key => $value) {
				// Ignore DOM hints
				if(DevblocksPlatform::strStartsWith($key, '@')) continue;
				
				$tagName = 'item';
				$tagAttributes = [];
				
				if(is_array($value) && is_int($key)) {
					$tagName = $value['@tag'] ?? $tagName;
					$tagAttributes = $value['@attributes'] ?? [];
				} else if(is_string($key)) {
					$tagName = $key;
				}
				
				$element = $doc->createElement($tagName);
				
				if($tagAttributes) {
					foreach($tagAttributes as $attrName => $attrValue) {
						$element->setAttribute($attrName, $attrValue);
					}
				}
				
				if(is_array($value)) {
					$arrayToXml($value, $doc, $element);
				} else if(is_scalar($value) || $value instanceof Twig\Markup) {
					$textNode = str_replace("\r","", strval($value));
					$element->textContent = $textNode;
				}
				
				$parent->appendChild($element);
			}
		};
		
		try {
			$dom = new DOMDocument('1.0', 'UTF-8');
			$dom->formatOutput = boolval($format);
			
			$arrayToXml($array, $dom, $dom);
			
			return $dom->saveXML($dom->documentElement);
		} catch (Throwable) {}
		
		return '';
	}
	
	public function getTests() {
		return array(
			new \Twig\TwigTest('numeric', [$this, 'test_numeric']),
			new \Twig\TwigTest('pattern', [$this, 'test_pattern']),
			new \Twig\TwigTest('prefixed', [$this, 'test_prefixed']),
			new \Twig\TwigTest('record type', [$this, 'test_record_type']),
			new \Twig\TwigTest('suffixed', [$this, 'test_suffixed']),
		);
	}
	
	function test_numeric($value) : bool {
		return is_numeric($value);
	}
	
	function test_pattern($value, ...$patterns) : bool {
		if(!is_array($patterns))
			return false;
		
		if(!is_array($value)) {
			if(!is_string($value) && !is_numeric($value))
				return false;
			
			$value = [$value];
		}
		
		$patterns = DevblocksPlatform::services()->string()->arrayExpand($patterns);
		
		foreach($patterns as $pattern) {
			$pattern = DevblocksPlatform::strToRegExp($pattern);
			
			foreach($value as $v) {
				if(preg_match($pattern, $v))
					return true;
			}
		}
		
		return false;
	}

	function test_record_type($record_type, ...$allowed_record_types) : bool {
		if(!is_string($record_type))
			return false;
		
		if(!is_array($allowed_record_types))
			return false;
		
		if(false == ($record_context = Extension_DevblocksContext::getByAlias($record_type)))
			return false;
		
		if(false == ($allowed_record_contexts = Extension_DevblocksContext::getByAliases($allowed_record_types)))
			return false;
		
		return in_array($record_context->id, array_keys($allowed_record_contexts));
	}

	function test_prefixed($value, ...$prefixes) : bool {
		if(!is_string($value))
			return false;
		
		return DevblocksPlatform::strStartsWith($value, $prefixes);
	}
	
	function test_suffixed($value, ...$suffixes) : bool {
		if(!is_string($value) && !is_string($suffixes))
			return false;
		
		return DevblocksPlatform::strEndsWith($value, $suffixes);
	}
};