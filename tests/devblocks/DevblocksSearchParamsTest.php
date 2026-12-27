<?php
use PHPUnit\Framework\TestCase;

class SearchFields_TestOrConditions extends DevblocksSearchFields {
	static function getFields() {
		return [
			'a' => new DevblocksSearchField('a', 'test', 'a'),
			'b' => new DevblocksSearchField('b', 'test', 'b'),
			'acl' => new DevblocksSearchField('acl', 'test', 'acl'),
		];
	}
	
	static function getTableName() : string { return 'test'; }
	static function getPrimaryKey() : string { return 'test.id'; }
	static function getCustomFieldContextKeys() { return []; }
	static function getLabelsForKeyValues($key, $values) { return $values; }
	
	static function getWhereSQL(DevblocksSearchCriteria $param) {
		// A filter whose SQL is an unparenthesized OR, like several owners
		return match($param->field) {
			'a' => 'x = 1 OR x = 2',
			'b' => '',
			'acl' => 'owner = 1',
		};
	}
}

class DAO_TestOrConditions extends DevblocksORMHelper {
	static function parse(array $params) : array {
		return self::_parseSearchParams($params, [], SearchFields_TestOrConditions::class);
	}
}

class DevblocksSearchParamsTest extends TestCase {
	function testTopLevelConditionsAreParenthesized() {
		list(, $wheres) = DAO_TestOrConditions::parse([
			new DevblocksSearchCriteria('a', DevblocksSearchCriteria::OPER_EQ, 1),
			new DevblocksSearchCriteria('acl', DevblocksSearchCriteria::OPER_EQ, 1),
		]);
		
		$this->assertEquals('(x = 1 OR x = 2) AND (owner = 1)', implode(' AND ', $wheres));
	}
	
	function testGroupedConditionsAreParenthesized() {
		list(, $wheres) = DAO_TestOrConditions::parse([
			[
				DevblocksSearchCriteria::GROUP_AND,
				new DevblocksSearchCriteria('a', DevblocksSearchCriteria::OPER_EQ, 1),
				new DevblocksSearchCriteria('b', DevblocksSearchCriteria::OPER_EQ, 1),
				new DevblocksSearchCriteria('acl', DevblocksSearchCriteria::OPER_EQ, 1),
			],
		]);
		
		// Empty conditions in a group are skipped
		$this->assertEquals(['((x = 1 OR x = 2) AND (owner = 1))'], array_values($wheres));
	}
	
	function testEmptyConditionsAreSkipped() {
		list(, $wheres) = DAO_TestOrConditions::parse([
			new DevblocksSearchCriteria('b', DevblocksSearchCriteria::OPER_EQ, 1),
		]);
		
		$this->assertEquals([], $wheres);
	}
}
