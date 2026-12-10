{* diggmoderation/list: the moderation actions and the stories with open reports. Shared admin components only
   (components.css: a4-page, a4-pagehead, a4-card, a4-table, a4-btn, a4-tag, a4-notice); no style of its own. *}
<div class="a4-page">
<div class="a4-pagehead">
    <div class="a4-pagehead-main">
        <h1 class="a4-pagehead-title">Story moderation</h1>
        <p class="a4-pagehead-sub">Reports from members, and what was done at {ezini( 'ModerationSettings', 'Threshold', 'diggmoderation.ini' )} reports.</p>
    </div>
</div>

{if $message}
    <div class="a4-notice" role="status">
        {if $message.ok}Done.{else}Not done:{/if} {$message.message|wash}
    </div>
{/if}

<section class="a4-card">
    <div class="a4-card-head"><h2 class="a4-card-title">Actions ({$total})</h2></div>
    <div class="a4-card-body">
    {if $rows}
    <div class="a4-table-wrap">
    <table class="a4-table">
        <thead><tr>
            <th scope="col">#</th>
            <th scope="col">Story</th>
            <th scope="col">Reports</th>
            <th scope="col">Action</th>
            <th scope="col">Status</th>
            <th scope="col">When</th>
            <th scope="col">Change</th>
        </tr></thead>
        <tbody>
        {foreach $rows as $row}
        <tr>
            <td class="a4-num">{$row.action.id}</td>
            <td>
                {if $row.card}
                    <a href={concat( '/content/view/full/', $row.card.node_id )|ezurl}>{$row.card.title|wash}</a>
                    <div class="a4-meta">{$row.card.category|wash} &middot; {$row.card.submitter|wash}{if $row.card.hidden} &middot; <span class="a4-tag">hidden</span>{/if}</div>
                {else}
                    <span class="a4-muted">object {$row.action.contentobject_id} (removed or in the trash)</span>
                {/if}
            </td>
            <td>
                {if $row.card}{foreach $row.card.reasons as $r}{if $r.count|gt( 0 )}<span class="a4-tag">{$r.label|wash} {$r.count}</span> {/if}{/foreach}{/if}
            </td>
            <td>{$row.action.action|wash}{if $row.target} &rarr; {$row.target|wash}{/if}<div class="a4-meta">{$row.action.reason|wash}{if $row.by}, by {$row.by|wash}{else}, automatic{/if}</div></td>
            <td><span class="a4-tag">{$row.action.status|wash}</span></td>
            <td class="a4-nowrap">{$row.action.created|l10n( 'shortdatetime' )}</td>
            <td>
                {if $row.card}
                {if $row.action.is_in_force}
                <form method="post" action={'diggmoderation/list'|ezurl} class="a4-actions">
                    <input type="hidden" name="ActionID" value="{$row.action.id}" />
                    <input type="hidden" name="Operation" value="revert" />
                    <button type="submit" class="a4-btn a4-btn-primary a4-btn-small" name="OperationButton" value="1">Revert</button>
                </form>
                {/if}
                <form method="post" action={'diggmoderation/list'|ezurl} class="a4-actions">
                    <input type="hidden" name="ActionID" value="{$row.action.id}" />
                    <label class="a4-sr-only" for="dm-op-{$row.action.id}">Operation</label>
                    <select id="dm-op-{$row.action.id}" name="Operation" class="a4-input">
                        {foreach $operations as $op => $label}<option value="{$op}">{$label|wash}</option>{/foreach}
                        {if $move_targets}<option value="move">Move to category</option>{/if}
                    </select>
                    {if $move_targets}
                    <label class="a4-sr-only" for="dm-target-{$row.action.id}">Category</label>
                    <select id="dm-target-{$row.action.id}" name="TargetNodeID" class="a4-input">
                        {foreach $move_targets as $target_id => $target_name}<option value="{$target_id}">{$target_name|wash}</option>{/foreach}
                    </select>
                    {/if}
                    <button type="submit" class="a4-btn a4-btn-small" name="OperationButton" value="1">Apply</button>
                </form>
                {/if}
            </td>
        </tr>
        {/foreach}
        </tbody>
    </table>
    </div>
    {include name=navigator uri='design:navigator/google.tpl' page_uri='diggmoderation/list' item_count=$total view_parameters=hash( 'offset', $offset ) item_limit=$limit}
    {else}
        <p class="a4-empty">No action has been taken yet.</p>
    {/if}
    </div>
</section>

<section class="a4-card">
    <div class="a4-card-head"><h2 class="a4-card-title">Open reports below the threshold</h2></div>
    <div class="a4-card-body">
    {if $open}
    <div class="a4-table-wrap">
    <table class="a4-table">
        <thead><tr><th scope="col">Story</th><th scope="col">Reports</th><th scope="col">Last report</th></tr></thead>
        <tbody>
        {foreach $open as $item}
        <tr>
            <td><a href={concat( '/content/view/full/', $item.card.node_id )|ezurl}>{$item.card.title|wash}</a><div class="a4-meta">{$item.card.category|wash} &middot; {$item.card.submitter|wash}</div></td>
            <td>{$item.card.members} / {$item.card.threshold} {foreach $item.card.reasons as $r}{if $r.count|gt( 0 )}<span class="a4-tag">{$r.label|wash} {$r.count}</span> {/if}{/foreach}</td>
            <td class="a4-nowrap">{$item.last|l10n( 'shortdatetime' )}</td>
        </tr>
        {/foreach}
        </tbody>
    </table>
    </div>
    {else}
        <p class="a4-empty">No open reports.</p>
    {/if}
    </div>
</section>
</div>
