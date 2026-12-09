{$cf_id = str_replace('cf_', '', $k)}
<div style="margin-bottom:5px;max-width:200px;">
<div class="cerb-field-cell-label">{$v.label}</div>
{if $v.type == Model_CustomField::TYPE_CHECKBOX}
	{if $v.value}{'common.yes'|devblocks_translate}{else}{'common.no'|devblocks_translate}{/if}
{elseif $v.type == Model_CustomField::TYPE_DATE}
	<abbr title="{$v.value|devblocks_date}">{$v.value|devblocks_prettytime}</abbr>
{elseif $v.type == Model_CustomField::TYPE_CURRENCY}
	{$currency = DAO_Currency::get($v.params.currency_id)}
	{if $currency}
	{$currency->symbol} {DevblocksPlatform::strFormatDecimal($v.value, $currency->decimal_at)} {$currency->code}
	{else}
	{$v.value}
	{/if}
{elseif $v.type == Model_CustomField::TYPE_DECIMAL}
	{$decimal_at = $v.params.decimal_at}
	{if $decimal_at}
	{DevblocksPlatform::strFormatDecimal($v.value, $decimal_at)}
	{else}
	{$v.value}
	{/if}
{elseif $v.type == Model_CustomField::TYPE_SINGLE_LINE}
	{if $v.value}
	{$v.value|escape|devblocks_hyperlinks nofilter}
	{/if}
{elseif $v.type == Model_CustomField::TYPE_MULTI_LINE}
	{if $v.value}
		{if strlen($v.value) > 128 || false != strpos($v.value,"\n")}
		<span>
			{$v.value|truncate:128} [<a data-cerb-link="expand">expand</a>]
		</span>
		<div style="display:none;">
			{$v.value|escape|devblocks_hyperlinks|nl2br nofilter}
			<br>
			[<a data-cerb-link="collapse">collapse</a>]
		</div>
		{$script_id = uniqid('script')}
		<script nonce="{DevblocksPlatform::getRequestNonce()}" id="{$script_id}" type="text/javascript">
		$(function() {
			let $script = $('#{$script_id}');

			$script.parent().find('[data-cerb-link=expand]').on('click', function(e) {
				e.stopPropagation();
				$(this).parent().next('div').fadeIn().end().hide();
			});

			$script.parent().find('[data-cerb-link=collapse]').on('click', function(e) {
				e.stopPropagation();
				$(this).parent().hide().prev('span').fadeIn();
			});
		});
		</script>
		{else}
			{$v.value}
		{/if}
	{/if}
{elseif $v.type == Model_CustomField::TYPE_URL}
	{if DevblocksPlatform::strStartsWith($v.value, ['http://','https://'], false)}
	<a href="{$v.value}" target="_blank" rel="noopener">{$v.value}</a>
	{else}
	{$v.value}
	{/if}
{elseif $v.type == Model_CustomField::TYPE_WORKER}
	{if !isset($workers)}{$workers = DAO_Worker::getAll()}{/if}
	{if isset($workers.{$v.value})}
		<span class="cerb-ui-pill">
			<img src="{devblocks_url}c=avatars&context=worker&context_id={$v.value}{/devblocks_url}?v={$workers.{$v.value}->updated}" style="height:16px;width:16px;border-radius:16px;">
			<a class="cerb-peek-trigger" data-context="{CerberusContexts::CONTEXT_WORKER}" data-context-id="{$v.value}">{$workers.{$v.value}->getName()}</a>
		</span>
	{/if}
{elseif $v.type == Model_CustomField::TYPE_LIST}
	{if is_array($v.value)}
		{implode(', ', $v.value)}
	{/if}
{elseif $v.type == Model_CustomField::TYPE_MULTI_CHECKBOX}
	{if is_array($v.value)}
		{implode(', ', $v.value)}
	{/if}
{elseif $v.type == Model_CustomField::TYPE_LINK}
	{$link_context_ext = Extension_DevblocksContext::getByAlias($v.params.context|default:'', true)}
	{if is_a($link_context_ext, 'Extension_DevblocksContext')}
		{$link_meta = $link_context_ext->getMeta($v.value)}
		{if $link_meta && ($link_context_ext->id == CerberusContexts::CONTEXT_APPLICATION || $v.value)}
			<span class="cerb-ui-pill" style="white-space:normal;">
				{if $link_context_ext->id == CerberusContexts::CONTEXT_APPLICATION}
				<img src="{devblocks_url}c=avatars&context=app&context_id={$v.value}{/devblocks_url}?v={$link_meta.updated}" style="height:16px;width:16px;border-radius:16px;">
				{else}
					{if $v.value}
						{if $link_context_ext->hasOption('avatars')}
						<img src="{devblocks_url}c=avatars&context={$link_context_ext->manifest->params.alias}&context_id={$v.value}{/devblocks_url}?v={$link_meta.updated}" style="height:16px;width:16px;border-radius:16px;">
						{/if}
					{/if}
				{/if}

				{if $link_context_ext->hasOption('cards')}
					<a class="cerb-peek-trigger" data-context="{$v.params.context}" data-context-id="{$v.value}">{$link_meta.name|truncate:64}</a>
				{else}
					{$link_meta.name|truncate:64}
				{/if}
			</span>
		{/if}
	{/if}
{elseif $v.type == Model_CustomField::TYPE_FILE}
	{$file_id = $v.value}
	{$file = DAO_Attachment::get($file_id)}
	{if $file}
		<span class="cerb-ui-pill" style="white-space:normal;word-break:break-word;">
			<span class="cerb-icons cerb-icon-paperclip"></span>
			<a class="cerb-peek-trigger" data-context="{CerberusContexts::CONTEXT_ATTACHMENT}" data-context-id="{$file->id}"{if !empty($file->mime_type)} title="{$file->mime_type}"{/if}>
				<b>{$file->name}</b>
				<span class="cerb-u-fgg-7">({$file->storage_size|devblocks_prettybytes})</span>
			</a>
		</span>
	{/if}
{elseif $v.type == Model_CustomField::TYPE_FILES}
	<div class="cerb-u-flex cerb-u-flex-column cerb-u-items-start cerb-u-gap-1">
		{foreach from=$v.value item=file_id}
			{$file = DAO_Attachment::get($file_id)}
			{if $file}
			<span class="cerb-ui-pill" style="white-space:normal;word-break:break-word;">
				<span class="cerb-icons cerb-icon-paperclip"></span>
				<a class="cerb-peek-trigger" data-context="{CerberusContexts::CONTEXT_ATTACHMENT}" data-context-id="{$file->id}"{if !empty($file->mime_type)} title="{$file->mime_type}"{/if}>
					<b>{$file->name}</b>
					<span class="cerb-u-fgg-7">({$file->storage_size|devblocks_prettybytes})</span>
				</a>
			</span>
			{/if}
		{/foreach}
	</div>
{elseif $v.type == 'context'}
	{$display_ctx = Extension_DevblocksContext::getByAlias($v.value|default:'', true)}
	{if is_a($display_ext, 'Extension_DevblocksContext')}
		{$display_ctx->manifest->name}
	{else}
		{$v.value}
	{/if}
{elseif $v.type == 'extension'}
	{$display_ext = DevblocksPlatform::getExtension($v.value|default:'', false)}
	{if is_a($display_ext, 'Extension_DevblocksContext')}
		{$display_ext->name}
	{else}
		{$v.value}
	{/if}
{elseif $v.type == 'meter'}
	{include file="devblocks:cerberusweb.core::internal/cerb_ui/meter_readonly.tpl" level=$v.params.level of=$v.params.of color=$v.params.color|default:'' label=$v.params.label|default:''}
{elseif $v.type == 'percent'}
	{$v.value*100}%
{elseif $v.type == 'phone'}
	<a href="tel:{$dict->$k}">{$v.value}</a>
{elseif $v.type == 'slider'}
	{include file="devblocks:cerberusweb.core::internal/cerb_ui/slider_readonly.tpl" value=$v.value min=$v.params.min max=$v.params.max midpoint=$v.params.mid width='100px' track_height='10px' thumb='12px'}
{elseif $v.type == 'size_bytes'}
	{$v.value|devblocks_prettybytes}
{elseif $v.type == 'time_mins'}
	{{$v.value*60}|devblocks_prettysecs:2}
{elseif $v.type == 'time_secs'}
	{$v.value|devblocks_prettysecs:2}
{elseif $v.type == 'timezone'}
	{$v.value}
{else}
	{if array_key_exists('id', $v) && array_key_exists('type', $v)}
		{$field_ext = Extension_CustomField::get($v.type)}
		{if $field_ext}
			{$field = DAO_CustomField::get($v.id)}
			{$field_ext->renderValue($field, $v.value)}
		{else}
			{$v.value}
		{/if}
	{else}
		{$v.value}
	{/if}
{/if}
</div>