<?php
use PHPUnit\Framework\TestCase;

class DevblocksStorageTest extends TestCase {
	public function testDiskStorageKeysStayInNamespace() {
		$namespace = 'phpunit_' . bin2hex(random_bytes(4));
		$namespace_path = APP_STORAGE_PATH . '/' . $namespace;
		$outside_file = APP_STORAGE_PATH . '/' . $namespace . '_outside.txt';
		
		mkdir($namespace_path . '/ab', 0770, true);
		file_put_contents($namespace_path . '/ab/1', 'inside');
		file_put_contents($outside_file, 'outside');
		
		try {
			$engine = new DevblocksStorageEngineDisk();
			
			$this->assertEquals('inside', $engine->get($namespace, 'ab/1'));
			$this->assertTrue($engine->exists($namespace, 'ab/1'));
			
			// A key can't leave its namespace's folder
			$this->assertFalse($engine->get($namespace, '../' . $namespace . '_outside.txt'));
			$this->assertFalse($engine->exists($namespace, '../' . $namespace . '_outside.txt'));
			$this->assertTrue($engine->delete($namespace, '../' . $namespace . '_outside.txt'));
			$this->assertFileExists($outside_file);
			
			// Or name the folder itself
			$this->assertFalse($engine->get($namespace, 'ab'));
			
		} finally {
			@unlink($namespace_path . '/ab/1');
			@rmdir($namespace_path . '/ab');
			@rmdir($namespace_path);
			@unlink($outside_file);
		}
	}
}
