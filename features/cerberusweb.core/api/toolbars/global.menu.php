<?php
class Toolbar_GlobalMenu extends Extension_Toolbar {
	const ID = 'cerb.toolbar.global.menu';
	
	function getPlaceholdersMeta() : array {
		return [
			[
				'key' => 'worker_*',
				'notes' => 'The active [worker](https://cerb.ai/docs/records/types/worker/#dictionary-placeholders) record. Supports key expansion.',
			],
		];
	}
	
	function getInteractionInputsMeta() : array {
		return [
		];
	}
	
	function getInteractionOutputMeta(): array {
		return [
		];
	}
	
	function getInteractionAfterMeta() : array {
		return [
		];
	}
	
	public static function getInteractionsMenu() {
		$active_worker = CerberusApplication::getActiveWorker();
		
		if(null == $active_worker)
			return [];
		
		$legacy_interactions = Event_GetInteractionsForWorker::getInteractionsByPointAndWorker('global', [], $active_worker);
		
		$toolbar_kata = '';
		
		if(null != ($toolbar = DAO_Toolbar::getByName('global.menu')))
			$toolbar_kata = $toolbar->getKata();
		
		if($legacy_interactions) {
			$legacy_kata = "\n" . DevblocksPlatform::services()->kata()->emit([
				'menu/legacy' => [
					'label' => '(Legacy Chat Bots)',
					'items' => Event_GetInteractionsForWorker::getInteractionsAsToolbarItems($legacy_interactions),
				],
			]) . "\n";
			
			$toolbar_kata .= $legacy_kata;
		}
		
		$toolbar_dict = DevblocksDictionaryDelegate::instance([
			'worker__context' => CerberusContexts::CONTEXT_WORKER,
			'worker_id' => $active_worker->id,
		]);
		
		return DevblocksPlatform::services()->ui()->toolbar()->parse($toolbar_kata, $toolbar_dict);		
	}
}