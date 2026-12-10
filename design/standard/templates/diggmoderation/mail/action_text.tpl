{* The plain-text part of a moderation mail: the same as mail/action.tpl, without markup. *}{if eq( $kind, 'action' )}Action taken: {$action_summary}{else}First report on a story{/if}

{$card.title}
{$card.url}
Category: {$card.category}
Submitted by {$card.submitter}, {$card.published|datetime( 'custom', '%Y-%m-%d %H:%i' )}
{if $card.hidden}Hidden{else}Visible{/if}, node {$card.node_id}

Reports: {$card.members} of {$card.threshold} members
{foreach $card.reasons as $r}
- {$r.label}: {$r.count}
{/foreach}
{if $action}

Action #{$action.id}: {$action_summary} ({$action.status}), {$action.created|datetime( 'custom', '%Y-%m-%d %H:%i' )}
{/if}
{if $links}

Each link opens a confirmation page; nothing changes until you press its button there, signed in as a moderator. Each link works once.
{foreach $links as $link}
{$link.label}: {$link.url}
{/foreach}
{/if}
{if $card.admin_url}
Open in admin: {$card.admin_url}
{/if}
{if $admin_list_url}
All reports: {$admin_list_url}
{/if}

--
{$site_name}, {$site_url}
