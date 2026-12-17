{$random = uniqid('moveto_')}
{$selected_group_id = $params.group_id}
{if empty($selected_group_id)}
	{$selected_group_id = key($groups)}
{/if}

<div id="{$random}">
<select name="{$namePrefix}[group_id]">
	{foreach from=$groups item=group key=group_id}
	<option value="{$group_id}" {if $group_id==$selected_group_id}selected="selected"{/if}>{$group->name}</option>
	{/foreach}
</select><!-- 
--><select name="{$namePrefix}[bucket_id]">
{foreach from=$group_buckets.{$selected_group_id} item=bucket key=bucket_id name=buckets}
	<option value="{$bucket_id}" {if $params.bucket_id==$bucket_id}selected="selected"{/if}>{$bucket->name}</option>
{/foreach}
</select>
</div>

<script nonce="{DevblocksPlatform::getRequestNonce()}" type="text/javascript">
$(function() {
	var $move_to = $('#{$random}');
	$move_to.find('select:nth(0)').change(function(e) {
		var $select_bucket = $move_to.find('select:nth(1)');
		$select_bucket.html('');
		
		var buckets = {
			{foreach from=$groups item=group key=group_id name=groups}
			"group_{$group_id}":{
				"id":"{$group_id}",
				"buckets":[
				{foreach from=$group_buckets.$group_id item=bucket key=bucket_id name=buckets}
					{ "id":{$bucket_id},"name":"{$bucket->name|escape:'javascript' nofilter}" }{if !$smarty.foreach.buckets.last},{/if}
				{/foreach}
				]
			}{if !$smarty.foreach.groups.last},{/if}
			{/foreach}
		};
		
		var group_id = $(this).val();
		var group_key = 'group_' + group_id;
		
		if(null == buckets[group_key])
			return;
		
		var group_buckets = buckets[group_key];
		
		for(i in group_buckets.buckets) {
			var $option = $('<option/>').attr('value',group_buckets.buckets[i].id).text(group_buckets.buckets[i].name);
			$select_bucket.append($option);
		}
		
		$select_bucket.focus();
	});
});
</script>