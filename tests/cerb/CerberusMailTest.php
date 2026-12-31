<?php
use PHPUnit\Framework\TestCase;

class CerberusMailTest extends TestCase {
	public function testWriteRfcAddress() {
		// No personal
		$expected = 'customer@example.com';
		$actual = CerberusMail::writeRfcAddress('customer@example.com', null);
		$this->assertEquals($expected, $actual);
		
		// Simple personal
		$expected = 'Customer <customer@example.com>';
		$actual = CerberusMail::writeRfcAddress('customer@example.com', 'Customer');
		$this->assertEquals($expected, $actual);
		
		// Dot in personal
		$expected = '"John Q. Customer" <john@example.com>';
		$actual = CerberusMail::writeRfcAddress('john@example.com', 'John Q. Customer');
		$this->assertEquals($expected, $actual);
		
		// Nested quotes
		$expected = '"Customer, James \"Jim\"" <jim@example.com>';
		$actual = CerberusMail::writeRfcAddress('jim@example.com', 'Customer, James "Jim"');
		$this->assertEquals($expected, $actual);
	}
	
	public function testParseRfcAddresses() {
		// Singular with no personal names
		$expected = [
			'jeff@example.com' => [
				'full_email' => 'jeff@example.com',
				'email' => 'jeff@example.com',
				'mailbox' => 'jeff',
				'host' => 'example.com',
				'personal' => '',
			],
		];
		$actual = CerberusMail::parseRfcAddresses('jeff@example.com');
		$this->assertEquals($expected, $actual);
		
		// Singular with no personal nor host
		$expected = [];
		$actual = CerberusMail::parseRfcAddresses('jeff');
		$this->assertEquals($expected, $actual);
		
		$expected = [
			'customer@example.com' => [
				'full_email' => 'customer@example.com',
				'email' => 'customer@example.com',
				'mailbox' => 'customer',
				'host' => 'example.com',
				'personal' => '',
			],
		];
		
		// Trailing comma
		$actual = CerberusMail::parseRfcAddresses('customer@example.com,');
		$this->assertEquals($expected, $actual);
		
		// Leading comma
		$actual = CerberusMail::parseRfcAddresses(',customer@example.com');
		$this->assertEquals($expected, $actual);
		
		// Multiple with no personal names and mixed delimiters
		$expected = [
			'customer@example.com' => [
				'full_email' => 'customer@example.com',
				'email' => 'customer@example.com',
				'mailbox' => 'customer',
				'host' => 'example.com',
				'personal' => '',
			],
			'boss@example.com' => [
				'full_email' => 'boss@example.com',
				'email' => 'boss@example.com',
				'mailbox' => 'boss',
				'host' => 'example.com',
				'personal' => '',
			],
			'partner@example.com' => [
				'full_email' => 'partner@example.com',
				'email' => 'partner@example.com',
				'mailbox' => 'partner',
				'host' => 'example.com',
				'personal' => '',
			],
		];
		$actual = CerberusMail::parseRfcAddresses('customer@example.com, boss@example.com; partner@example.com');
		$this->assertEquals($expected, $actual);
		
		// Multiple with mixed personal names and mixed delimiters
		$expected = [
			'customer@example.com' => [
				'full_email' => 'Customer Name <customer@example.com>',
				'email' => 'customer@example.com',
				'mailbox' => 'customer',
				'host' => 'example.com',
				'personal' => 'Customer Name',
			],
			'boss@example.com' => [
				'full_email' => 'Boss <boss@example.com>',
				'email' => 'boss@example.com',
				'mailbox' => 'boss',
				'host' => 'example.com',
				'personal' => 'Boss',
			],
			'partner@example.com' => [
				'full_email' => 'partner@example.com',
				'email' => 'partner@example.com',
				'mailbox' => 'partner',
				'host' => 'example.com',
				'personal' => '',
			],
		];
		$actual = CerberusMail::parseRfcAddresses('Customer Name <customer@example.com>, "Boss" <boss@example.com>; partner@example.com');
		$this->assertEquals($expected, $actual);
		
		// Quotes
		$expected = [
			'john@example.com' => [
				'full_email' => '"John Q. Customer" <john@example.com>',
				'email' => 'john@example.com',
				'mailbox' => 'john',
				'host' => 'example.com',
				'personal' => 'John Q. Customer',
			],
		];
		$actual = CerberusMail::parseRfcAddresses('"John Q. Customer" <john@example.com>');
		$this->assertEquals($expected, $actual);
		
		// Nested quotes
		$expected = [
			'jim@example.com' => [
				'full_email' => '"Customer, James \"Jim\"" <jim@example.com>',
				'email' => 'jim@example.com',
				'mailbox' => 'jim',
				'host' => 'example.com',
				'personal' => 'Customer, James "Jim"',
			],
		];
		$actual = CerberusMail::parseRfcAddresses('"Customer, James \"Jim\"" <jim@example.com>');
		$this->assertEquals($expected, $actual);
		
		// Formmail style
		$expected = [
			'customer@example.com' => [
				'full_email' => 'Customer Name <customer@example.com>',
				'email' => 'customer@example.com',
				'mailbox' => 'customer',
				'host' => 'example.com',
				'personal' => 'Customer Name',
			],
		];
		$actual = CerberusMail::parseRfcAddresses('customer@example.com (Customer Name)');
		$this->assertEquals($expected, $actual);
	}
	
	public function testDecodeMimeHeader() {
		// ISO-8859-1 quoted-printable with underscores
		$expected = 'Keld Jørn Simonsen <keld@example.com>';
		$actual = CerberusMail::decodeMimeHeader("=?ISO-8859-1?Q?Keld=20J=F8rn=20Simonsen?= <keld@example.com>");
		$this->assertEquals($expected, $actual);
	}
	
	public function testEscapeHashCommands() {
		// Lines from someone else that start with '#' can't run as the worker's #commands
		$this->assertEquals(
			" #comment hi\nText #notacommand\n #start note\r #unwatch",
			CerberusMail::escapeHashCommands("#comment hi\nText #notacommand\n#start note\r#unwatch")
		);
		
		$this->assertEquals('No commands', CerberusMail::escapeHashCommands('No commands'));
	}
	
	public function testBuildTemplateKeepingHashCommands() {
		$tpl_builder = DevblocksPlatform::services()->templateBuilder();
		$dict = DevblocksDictionaryDelegate::instance(['content' => "Hello\n#close\n#comment outside"]);
		
		// The worker's own #commands and ## comments stay; placeholder text is escaped
		$this->assertEquals(
			"#unwatch\n## Note\nHello\n #close\n #comment outside\n#comment ok",
			CerberusMail::buildTemplateKeepingHashCommands(
				"#unwatch\n## Note\n{{content}}\n#comment {# hidden #}ok",
				fn($template) => $tpl_builder->build($template, $dict)
			)
		);
	}
	
	public function testIsMessageVisibleToContact() {
		$ids = [10];
		$emails = ['Customer@example.com'];
		
		// The contact's own message, and another sender's mail on the same ticket
		$this->assertTrue(CerberusMail::isMessageVisibleToContact(false, false, 10, [], $ids, $emails));
		$this->assertFalse(CerberusMail::isMessageVisibleToContact(false, false, 11, [], $ids, $emails));
		
		// A worker reply sent to the contact
		$this->assertTrue(CerberusMail::isMessageVisibleToContact(true, false, 1, ['to' => '"Customer" <customer@example.com>'], $ids, $emails));
		$this->assertTrue(CerberusMail::isMessageVisibleToContact(true, false, 1, ['to' => 'other@example.com', 'cc' => 'customer@example.com'], $ids, $emails));
		
		// A worker forward to someone else
		$this->assertFalse(CerberusMail::isMessageVisibleToContact(true, false, 1, ['to' => 'supplier@example.com'], $ids, $emails));
		
		// A reply that was never sent
		$this->assertFalse(CerberusMail::isMessageVisibleToContact(true, true, 1, ['to' => 'customer@example.com'], $ids, $emails));
	}
}
