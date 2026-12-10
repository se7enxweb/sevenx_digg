{* The "Moderation" box of a story's full view: a member reports the story with one reason.
   {include uri='design:diggmoderation/form.tpl' node=$node}
   The reasons are the options of the story's moderation attribute ([ModerationSettings] ReasonAttribute), limited
   to [ModerationSettings] ReasonList; posted to diggmoderation/report with the form token of ezformtoken (added to
   every post form on output). A visitor who is not signed in gets a link to sign in instead. *}
{if eq( ezini( 'ModerationSettings', 'Moderation', 'diggmoderation.ini' ), 'enabled' )}
{def $dm_reasons=ezini( 'ModerationSettings', 'ReasonList', 'diggmoderation.ini' )
     $dm_attribute=ezini( 'ModerationSettings', 'ReasonAttribute', 'diggmoderation.ini' )
     $dm_labels=hash()}
{foreach $dm_reasons as $dm_reason}
    {set $dm_labels=$dm_labels|merge( hash( $dm_reason, ezini( concat( 'Reason_', $dm_reason ), 'Name', 'diggmoderation.ini' ) ) )}
{/foreach}
{if and( $dm_attribute, is_set( $node.data_map[$dm_attribute] ) )}
    {foreach $node.data_map[$dm_attribute].class_content.options as $dm_option}
        {if $dm_reasons|contains( $dm_option.identifier )}
            {set $dm_labels=$dm_labels|merge( hash( $dm_option.identifier, $dm_option.name ) )}
        {/if}
    {/foreach}
{/if}
<div class="digg-moderation" id="moderation">
    {if fetch( 'user', 'current_user' ).is_logged_in}
    <form method="post" action={'diggmoderation/report'|ezurl} class="digg-moderation-form">
        <fieldset class="digg-moderation-fieldset">
            <legend class="digg-moderation-legend"><a href={'/about/moderation'|ezurl}>Moderation</a></legend>
            <input type="hidden" name="ContentObjectID" value="{$node.object.id}" />
            <ul class="digg-moderation-reasons">
            {foreach $dm_reasons as $dm_reason}
                <li><label><input type="radio" name="Reason" value="{$dm_reason|wash}" required="required" /> {$dm_labels[$dm_reason]|wash}</label></li>
            {/foreach}
            </ul>
            <button type="submit" class="digg-moderation-button" name="ReportButton" value="1">Report this story</button>
        </fieldset>
    </form>
    {else}
    <p class="digg-moderation-signin"><a href={'/about/moderation'|ezurl}>Moderation</a>: <a href={'/user/login'|ezurl}>sign in</a> to report this story as {foreach $dm_reasons as $dm_reason}{$dm_labels[$dm_reason]|wash}{delimiter}, {/delimiter}{/foreach}.</p>
    {/if}
</div>
{undef $dm_reasons $dm_attribute $dm_labels}
{/if}
