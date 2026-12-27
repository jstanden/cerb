<?php
use PHPUnit\Framework\TestCase;

class CerberusContextsTest extends TestCase {
	function testActivityLogHtmlEscapesMessage() {
		$vars = [
			'actor' => 'Kina &lt;x&gt;',
			'target' => '<a href="https://example.com/" class="subject">Ticket</a>',
			't' => '&lt;img&gt;',
		];
		
		// The message is text; only the (already escaped) variables are HTML
		$this->assertEquals(
			'&lt;b&gt;Hi&lt;/b&gt; Kina &lt;x&gt; on <a href="https://example.com/" class="subject">Ticket</a>',
			CerberusContexts::buildActivityLogHtml('<b>Hi</b> {{actor}} on {{target}}', $vars)
		);
		
		// Filters can't turn a message or a variable into raw HTML
		$this->assertEquals(
			'&lt;img src=x&gt; &lt;img&gt;',
			CerberusContexts::buildActivityLogHtml('{{"<img src=x>"|raw}} {{t|url_decode|unescape}}', $vars)
		);
	}
}
