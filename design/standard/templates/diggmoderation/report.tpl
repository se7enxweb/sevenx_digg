{* The answer to a report (diggmoderation/report). *}
<div class="digg-moderation-page">
    <h1>Moderation</h1>
    {switch match=$status}
    {case match='ok'}
        <p class="digg-moderation-notice">Thank you. Your report ({if is_set( $reason_labels[$reason] )}{$reason_labels[$reason]|wash}{else}{$reason|wash}{/if}) was recorded. When enough members report a story, the moderators act on it.</p>
    {/case}
    {case match='anonymous'}
        <p class="digg-moderation-notice">Please <a href={'/user/login'|ezurl}>sign in</a> to report a story.</p>
    {/case}
    {case match='invalid_reason'}
        <p class="digg-moderation-notice">Please choose one of the reasons.</p>
    {/case}
    {case match='own_story'}
        <p class="digg-moderation-notice">You cannot report your own story.</p>
    {/case}
    {case match='disabled'}
        <p class="digg-moderation-notice">Reporting is switched off at the moment.</p>
    {/case}
    {case}
        <p class="digg-moderation-notice">This story cannot be reported.</p>
    {/case}
    {/switch}
    {if $node}
        <p><a href={$node.url_alias|ezurl}>Back to the story</a></p>
    {else}
        <p><a href={'/'|ezurl}>Back to the front page</a></p>
    {/if}
</div>
