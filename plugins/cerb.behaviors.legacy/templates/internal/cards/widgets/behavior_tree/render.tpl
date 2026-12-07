{if $is_writeable}
<div id="cardWidget{$widget->getUniqueId($behavior->id)}" class="cerb-code-editor-toolbar">
    {if $active_worker->is_superuser}<button type="button" class="cerb-code-editor-toolbar-button" data-cerb-button="simulate"><span class="cerb-icons cerb-icon-play"></span> {'common.simulator'|devblocks_translate|capitalize}</button>{/if}
    <button type="button" class="cerb-code-editor-toolbar-button" data-cerb-button="export"><span class="cerb-icons cerb-icon-file-export"></span> {'common.export'|devblocks_translate|capitalize}</button>
</div>
{/if}

{include file="devblocks:cerb.behaviors.legacy::internal/bot/behavior/tab.tpl"}

<script nonce="{DevblocksPlatform::getRequestNonce()}" type="text/javascript">
$(function() {
   var $widget = $('#cardWidget{$widget->getUniqueId($behavior->id)}');

   $widget.find('button[data-cerb-button=simulate]').on('click', function() {
       genericAjaxPopup('simulate_behavior', 'c=profiles&a=invoke&module=behavior&action=renderSimulatorPopup&trigger_id={$behavior->id}',null,false,'50%');
   });

   $widget.find('button[data-cerb-button=export]').on('click', function() {
       genericAjaxPopup('export_behavior','c=profiles&a=invoke&module=behavior&action=renderExportPopup&trigger_id={$behavior->id}',null,false,'50%');
   });
});
</script>