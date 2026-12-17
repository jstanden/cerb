<?php
namespace Cerb\Automation\Builder\Trigger\InteractionWebsite\Awaits;

use _DevblocksValidationService;
use DevblocksPlatform;
use Model_AutomationContinuation;

class LlmTranscriptAwait extends AbstractAwait {
	function invoke(string $prompt_key, string $action, Model_AutomationContinuation $continuation) {
		return false;
	}

	function validate(_DevblocksValidationService $validation) {
	}
	
	function formatValue() {
		return $this->_value;
	}
	
	function render(Model_AutomationContinuation $continuation) {
		$tpl = DevblocksPlatform::services()->templateSandbox();
		$llm = DevblocksPlatform::services()->llm();
		$session = \ChPortalHelper::getSession();
		
		$label = $this->_data['label'] ?? null;
		$transcript_id = $this->_data['session_id'] ?? null;
		$tool_labels = $this->_data['tool_labels'] ?? null;
		$limit = 250; // [TODO] Configurable
		
		$transcript = \DAO_LlmAgentSession::get($transcript_id);
		$tpl->assign('transcript', $transcript);
		
		if(!($llm_provider = $llm->getProvider($transcript->provider, [], validate: false)))
			return;
		
		if(!($messages = \DAO_LlmAgentMessage::getMessagesBySession($transcript_id, $limit)))
			$messages = [];
		
		// Convert the messages into a neutral format using providers
		$messages = array_map(fn($message) => $llm_provider->convertToGenericMessage($message->data, $message->uuid), $messages);
		$tpl->assign('transcript_messages', $messages);
		
		// Model and visitor text is sanitized, without outside images (they'd load in the visitor's browser).
		// This is done here because the sandboxed template can't call DevblocksPlatform.
		$filter_embeds = new \Cerb_HTMLPurifier_URIFilter_NoExternalEmbeds();
		$messages_html = [];
		
		foreach($messages as $message_key => $message) {
			$message_text = implode('', array_map(
				fn($content) => 'text' == ($content['type'] ?? null) ? strval($content['content'] ?? '') : '',
				$message->getMessages()
			));
			
			$messages_html[$message_key] = DevblocksPlatform::purifyHTML(
				DevblocksPlatform::parseMarkdown($message_text, true),
				false,
				true,
				[$filter_embeds]
			);
		}
		
		$tpl->assign('transcript_messages_html', $messages_html);
		
		$tpl->assign('tool_labels', $tool_labels);
		
		$tpl->assign('continuation_token', $continuation->token);
		$tpl->assign('session', $session);
		$tpl->assign('label', $label);
		$tpl->assign('var', $this->_key);
		$tpl->display('devblocks:cerberusweb.core::automations/triggers/interaction.website/await/llm_transcript.tpl');
	}
}