<?php
use PHPUnit\Framework\TestCase;

class DevblocksGpgTest extends TestCase {
	function testVerifyRejectsDetachedSignatureWithOtherPackets() {
		$gpg = DevblocksPlatform::services()->gpg();
		
		// A "signature" whose packets carry their own data to verify instead of ours
		$literal = new OpenPGP_LiteralDataPacket('Some other text', ['format' => 'u', 'filename' => 'stuff.txt']);
		$compressed = new OpenPGP_CompressedDataPacket(new OpenPGP_Message([$literal]), 1);
		
		$signature = new OpenPGP_SignaturePacket();
		$signature->signature_type = 0x00;
		$signature->key_algorithm = 1;
		$signature->hash_algorithm = 8;
		$signature->hashed_subpackets = [];
		$signature->unhashed_subpackets = [new OpenPGP_SignaturePacket_IssuerPacket('0123456789ABCDEF')];
		$signature->hash_head = 'ab';
		$signature->data = ['x' => "\x00\x01\xff"];
		
		$armored = OpenPGP::enarmor((new OpenPGP_Message([$compressed, $signature]))->to_bytes(), 'PGP SIGNATURE');
		
		$this->assertFalse($gpg->verify('The real message', $armored));
	}
	
	function testVerifyRejectsKeySignatures() {
		$gpg = DevblocksPlatform::services()->gpg();
		
		// A key's self-signature (0x13) isn't a signature over a document
		$signature = new OpenPGP_SignaturePacket();
		$signature->signature_type = 0x13;
		
		$this->assertFalse($gpg->verify('The real message', $signature));
	}
}
