{* The confirmation page of a moderation mail's action link (diggmoderation/confirm). Opening it changes nothing;
   the button does, for a signed-in moderator, once per link. *}
<div class="digg-moderation-page">
    <h1>Moderation: {$operation_label|wash}</h1>

    {if $done}
        {if $done.ok}
            <p class="digg-moderation-notice digg-moderation-notice--ok">Done: {$operation_label|wash}.{if $done.message} {$done.message|wash}{/if}</p>
        {else}
            <p class="digg-moderation-notice digg-moderation-notice--error">Not done: {$done.message|wash}</p>
        {/if}
    {elseif eq( $error, 'used' )}
        <p class="digg-moderation-notice digg-moderation-notice--error">This link was used already. Each link of a moderation mail works once.</p>
    {elseif eq( $error, 'expired' )}
        <p class="digg-moderation-notice digg-moderation-notice--error">This link has expired.{if $admin_list_url} Use the <a href="{$admin_list_url|wash}">moderation list</a> instead.{/if}</p>
    {elseif $error}
        <p class="digg-moderation-notice digg-moderation-notice--error">This link is not valid.</p>
    {/if}

    {if $card}
    <div class="digg-moderation-card">
        <h2><a href="{$card.url|wash}">{$card.title|wash}</a></h2>
        <p>{$card.category|wash} &middot; submitted by {$card.submitter|wash}{if $card.hidden} &middot; <strong>hidden</strong>{/if}</p>
        <ul class="digg-moderation-counts">
        {foreach $card.reasons as $r}
            <li>{$r.label|wash}: {$r.count}</li>
        {/foreach}
        </ul>
        {if $action}<p>Action #{$action.id}: {$action.action|wash} ({$action.reason|wash}), {$action.status|wash}, {$action.created|l10n( 'shortdatetime' )}</p>{/if}
    </div>
    {/if}

    {if and( $error|not, $done|not )}
        {if $is_logged_in|not}
            <p class="digg-moderation-notice">Sign in as a moderator, then open the link from the mail again: <a href={'/user/login'|ezurl}>sign in</a>.</p>
        {elseif $can_act|not}
            <p class="digg-moderation-notice digg-moderation-notice--error">Your account may not moderate stories.</p>
        {else}
            <form method="post" action={concat( 'diggmoderation/confirm/', $token )|ezurl} class="digg-moderation-confirm">
                {if eq( $operation, 'move' )}
                    <label for="digg-moderation-target">Category</label>
                    <select id="digg-moderation-target" name="TargetNodeID" required="required">
                    {foreach $move_targets as $target_id => $target_name}
                        <option value="{$target_id}">{$target_name|wash}</option>
                    {/foreach}
                    </select>
                {/if}
                <button type="submit" class="digg-moderation-button" name="ConfirmButton" value="1">{$operation_label|wash}</button>
                <p class="digg-moderation-small">The link works until {$expiry|l10n( 'shortdatetime' )} and only once.</p>
            </form>
        {/if}
    {/if}
</div>
