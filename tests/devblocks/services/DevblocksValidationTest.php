<?php
use PHPUnit\Framework\TestCase;

class DevblocksValidationTest extends TestCase {
	function testIdsAndNumbersAreWholeNumbers() {
		$validation = DevblocksPlatform::services()->validation();
		$validation->addField('id', 'ID')->id();
		$validation->addField('count', 'Count')->number();
		
		foreach([['id' => '3'], ['id' => 3], ['id' => 3.0], ['count' => '-2'], ['count' => ' 7 ']] as $values) {
			$error = null;
			$this->assertTrue($validation->validateAll($values, $error), json_encode($values));
		}
		
		// Permission checks and the database would round a decimal differently
		foreach([['id' => '3.6'], ['id' => 3.6], ['count' => '1.6'], ['count' => '1e3']] as $values) {
			$error = null;
			$this->assertFalse($validation->validateAll($values, $error), json_encode($values));
		}
	}
}
