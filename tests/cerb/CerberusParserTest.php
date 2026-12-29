<?php
use PHPUnit\Framework\TestCase;

class CerberusParserTest extends TestCase {
	private function _signedMessage() : string {
		return "From: a@example.com\r\nMIME-Version: 1.0\r\n"
			. "Content-Type: multipart/signed; micalg=pgp-sha256; protocol=\"application/pgp-signature\"; boundary=\"SIG\"\r\n"
			. "\r\nThis is a signed message\r\n"
			. "--SIG\r\nContent-Type: text/plain; charset=utf-8\r\n\r\nHello signed\r\nworld\r\n"
			. "--SIG\r\nContent-Type: application/pgp-signature\r\n\r\n-----BEGIN PGP SIGNATURE-----\r\nabc\r\n-----END PGP SIGNATURE-----\r\n"
			. "--SIG--\r\n";
	}
	
	function testPgpSignedContentIsTheShownPart() {
		if(!extension_loaded('mailparse'))
			$this->markTestSkipped('mailparse');
		
		[$signed_content, $signature] = CerberusParser::getPgpSignedContent(new MimeMessage('var', $this->_signedMessage()));
		
		$this->assertEquals("Content-Type: text/plain; charset=utf-8\r\n\r\nHello signed\r\nworld", $signed_content);
		$this->assertStringStartsWith('-----BEGIN PGP SIGNATURE-----', $signature);
	}
	
	function testPgpSignedContentRefusesAmbiguousParts() {
		if(!extension_loaded('mailparse'))
			$this->markTestSkipped('mailparse');
		
		// An encoded container
		$message = str_replace("boundary=\"SIG\"\r\n", "boundary=\"SIG\"\r\nContent-Transfer-Encoding: quoted-printable\r\n", $this->_signedMessage());
		$this->assertFalse(CerberusParser::getPgpSignedContent(new MimeMessage('var', $message)));
		
		// A signature part with parts of its own
		$message = preg_replace(
			'#Content-Type: application/pgp-signature\r\n\r\n.*?-----END PGP SIGNATURE-----\r\n#s',
			"Content-Type: application/pgp-signature; boundary=\"in\"\r\n\r\n--in\r\nContent-Type: text/html\r\n\r\n<b>x</b>\r\n--in--\r\n",
			$this->_signedMessage()
		);
		$this->assertFalse(CerberusParser::getPgpSignedContent(new MimeMessage('var', $message)));
	}
}
