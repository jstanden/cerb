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
}
