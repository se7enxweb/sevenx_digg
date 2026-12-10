{* $userDuggStory: true while the reader may digg the story. Every anonymous visitor shares the anonymous user,
   whose votes the vote module tells apart by session, and the page is cached for all of them: never take one
   visitor's vote as everybody's, or the "digg it" link of that story does nothing for every other visitor. *}
{def $userDuggStory=true()
     $digg_front_node=ezini( 'VoteSettings', 'FrontPageNodeID', 'sevenx_digg.ini' )
     $digg_categories_node=ezini( 'VoteSettings', 'CategoriesNodeID', 'sevenx_digg.ini' )
     $digg_notice_url=ezini( 'VoteSettings', 'NoticeURL', 'sevenx_digg.ini' )
     $digg_ajax=ezini( 'VoteSettings', 'AjaxVote', 'sevenx_digg.ini' )|eq( 'enabled' )}
{if $digg_notice_url|eq( '' )}{set $digg_notice_url='#'}{/if}
{if $currentUserID|ne( 10 )}{set $userDuggStory=dugg( $node.object.id, $currentUserID )|not}{/if}
<form method="post" action={"contextual/action"|ezurl} name="digg{$node.node_id}" id="digg{$node.node_id}"{if $digg_ajax} data-digg-ajax="1"{/if}>
        <input type="hidden" name="ContentNodeID" value="{$node.node_id}" />
        <input type="hidden" name="ContentObjectID" value="{$node.object.id}" />
        <input type="hidden" name="ViewMode" value="full" />
        <input type="hidden" name="collection_redirect" value="{if and( $digg_front_node|ne( '' ), $current_node.node_id|eq( $digg_front_node ) )}/{else}{if and( $digg_categories_node|ne( '' ), $node.parent.parent.node_id|eq( $digg_categories_node ) )}{if $userDuggStory}{$node.url_alias|ezurl('no')}{else}{$node.parent.url_alias|ezurl('no')}{/if}{else}/{/if}{/if}" />

    <div class="content-diggs" style="display:none">

{let option_id=cond( is_set( $#collection_attributes[$attribute.id]), $#collection_attributes[$attribute.id].data_int, false() )}
<div class="block">
<label>{$attribute.content.name}:</label>
{section show=$attribute.content.option_list}

{section show=$attribute.content.option_list|count|lt( 6 )}

{section var=Options loop=$attribute.content.option_list}
<label>
<input type="radio" name="ContentObjectAttribute_data_option_value_{$attribute.id}" value="{$Options.item.id}" {if $Options.item.id|eq( $option_id )}checked="checked"{/if} />
{$Options.item.value|wash()}
</label>
{/section}

{section-else}
<select name="ContentObjectAttribute_data_option_value_{$attribute.id}">
{section var=Options loop=$attribute.content.option_list}
<option value="{$Options.item.id}" {if $Options.item.id|eq( $option_id )}selected="selected"{/if}>{$Options.item.value|wash()}</option>
{/section}
</select>
{/section}

{section-else}
{'There are no options.'|i18n( 'design/standard/content/datatype' )}
{/section}
{/let}
</div>

        {if is_unset( $versionview_mode )}
        <input class="button" type="submit" id="ActionCollectDiggInformation{$node.node_id}" name="ActionCollectDiggInformation" value="{"Digg it"|i18n("design/ezwebin/full/poll")}" />
        <input class="button" type="submit" name="ActionCollectDiggInformation" value="{"UnDigg it"|i18n("design/ezwebin/full/poll")}" />
        {/if}

           </div>
{* The vote control comes after the option fields: without JavaScript the "undigg" button's option (1) is posted
   after the radios and so is the one the server reads. The links are for JavaScript (digg_vote.js and their
   onclick), the <noscript> buttons post the form without it. *}
    <ul class="news-digg">
      <li class="digg-count shade-5" id="main0"><a href=
      {if or( $digg_categories_node|eq( '' ), $current_node.parent.node_id|ne( $digg_categories_node ) )}
      {concat("/contextual/diggcollectedinfo/", $node.node_id, "/")|ezurl()}
      {else}
      {concat($node.url_alias, "/")|ezurl()}
      {/if} id="diggs0">{if $total_diggs|ne('')}{cache-block keys=$total_diggs}{$total_diggs}{/cache-block}{else}0{/if} diggs</a></li>
      {if or( $currentUserID|eq( 10 ), $userDuggStory )}
      <li class="digg-it" id="diglink0"><a class="digg-vote-js-only" onClick="{if $userDuggStory}document.getElementById('ActionCollectDiggInformation{$node.node_id}').click(); return false;{/if}" href="#">digg it</a><noscript><button type="submit" class="digg-vote-button" name="ActionCollectDiggInformation" value="Digg it">digg it</button></noscript></li>
      {else}<li class="undigg-it" id="undiglink0"><a onClick="document.getElementsByName('ContentObjectAttribute_data_option_value_{$node.data_map.diggs.id}')[1].checked = true;document.getElementById('ActionCollectDiggInformation{$node.node_id}').click(); return false;" href="{$digg_notice_url|wash}" class="digg-vote-js-only">undigg</a><noscript><input type="hidden" name="ActionCollectDiggInformation" value="UnDigg it" /><button type="submit" class="digg-vote-button" name="ContentObjectAttribute_data_option_value_{$attribute.id}" value="1">undigg</button></noscript></li>{/if}
    </ul>
        </form>
{undef $userDuggStory $digg_front_node $digg_categories_node $digg_notice_url $digg_ajax}
