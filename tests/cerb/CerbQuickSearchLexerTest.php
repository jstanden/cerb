<?php
use PHPUnit\Framework\TestCase;

class CerbQuickSearchLexerTest extends TestCase {
	private function _roundTrip(string $query) : string {
		$fields = CerbQuickSearchLexer::getFieldsFromQuery($query);
		return CerbQuickSearchLexer::getTokensAsQuery($fields[0]->tokens);
	}
	
	function testQuotedValuesStayQuotedWhenRebuilt() {
		// A quote inside a value is escaped, so it can't end the value and start a new filter
		$this->assertEquals('"a\\" status:o"', $this->_roundTrip('content:"a\\" status:o"'));
		$this->assertEquals('["x\\" id:1",3]', $this->_roundTrip('id:["x\\" id:1",3]'));
		
		// Parsing the rebuilt query again gives the same single value
		$query = $this->_roundTrip('id:["x\\" id:1",3]');
		$this->assertEquals($query, $this->_roundTrip('id:' . $query));
	}
	
	private function _textValues(array $tokens) : array {
		$values = [];
		
		foreach($tokens as $token) {
			if('T_TEXT' == $token->type)
				$values[] = $token->value;
			
			if($token->children)
				$values = array_merge($values, $this->_textValues($token->children));
		}
		
		return $values;
	}
	
	function testTypedMarkersAreOnlyText() {
		// A typed lexer marker can't close a group early: everything stays inside the one group
		$fields = CerbQuickSearchLexer::getFieldsFromQuery('messages:(isNotSent:n <$PC> secret)');
		$this->assertCount(1, $fields);
		$this->assertEquals('messages', $fields[0]->key);
		$this->assertCount(1, $fields[0]->tokens);
		$this->assertEquals('T_GROUP', $fields[0]->tokens[0]->type);
		$this->assertEquals(['n', '<$PC>', 'secret'], $this->_textValues($fields[0]->tokens));
		
		// Nor survive a rebuild and second parse as a marker
		$query = 'messages:' . $this->_roundTrip('messages:(isNotSent:n <$PC> <$Q:0> secret)');
		$fields = CerbQuickSearchLexer::getFieldsFromQuery($query);
		$this->assertCount(1, $fields);
		$this->assertCount(1, $fields[0]->tokens);
		$this->assertEquals(['n', '<$PC>', '<$Q:0>', 'secret'], $this->_textValues($fields[0]->tokens));
		
		// Quoted text keeps its literal markers
		$this->assertEquals('"a <$PO> b"', $this->_roundTrip('content:"a <$PO> b"'));
	}
}
