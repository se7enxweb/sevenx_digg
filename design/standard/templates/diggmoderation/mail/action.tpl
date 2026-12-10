{* The HTML part of a moderation mail (DiggModerationService::sendMail()). A mail client ignores style sheets, so
   the styles are written on the elements here (this is a mail, not a page of a design). Variables: kind (action,
   first_report), card (DiggModerationService::storyCard()), action, action_summary, links (operation, label, url),
   subject, site_name, site_url, admin_list_url, sent. *}<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8" />
<meta name="viewport" content="width=device-width, initial-scale=1" />
<title>{$subject|wash}</title>
</head>
<body style="margin:0;padding:0;background:#f1f3f5;font-family:-apple-system,'Segoe UI',Roboto,Helvetica,Arial,sans-serif;color:#1f2933;">
<div style="display:none;max-height:0;overflow:hidden;">{if eq( $kind, 'action' )}{$action_summary|wash}{else}First report{/if}: {$card.title|wash}</div>
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#f1f3f5;">
<tr><td align="center" style="padding:24px 12px;">
<table role="presentation" width="600" cellpadding="0" cellspacing="0" style="max-width:600px;width:100%;background:#ffffff;border-radius:8px;border:1px solid #d9dee3;">
    <tr><td style="padding:16px 24px;border-bottom:1px solid #e4e7eb;">
        <span style="font-size:13px;color:#616e7c;">{$site_name|wash} &middot; story moderation</span><br />
        <span style="font-size:20px;font-weight:bold;color:{if eq( $kind, 'action' )}#b42318{else}#1f2933{/if};">{if eq( $kind, 'action' )}Action taken: {$action_summary|wash}{else}First report on a story{/if}</span>
    </td></tr>
    <tr><td style="padding:20px 24px;">
        <table role="presentation" width="100%" cellpadding="0" cellspacing="0">
        <tr>
            {if $card.thumbnail}<td width="112" valign="top" style="padding-right:16px;"><a href="{$card.url|wash}"><img src="{$card.thumbnail|wash}" width="112" alt="" style="display:block;border-radius:6px;border:0;max-width:112px;" /></a></td>{/if}
            <td valign="top">
                <a href="{$card.url|wash}" style="font-size:18px;font-weight:bold;color:#0b5cad;text-decoration:none;">{$card.title|wash}</a>
                <p style="margin:6px 0 0 0;font-size:13px;color:#616e7c;">
                    Category: <strong style="color:#1f2933;">{$card.category|wash}</strong><br />
                    Submitted by <strong style="color:#1f2933;">{$card.submitter|wash}</strong>, {$card.published|datetime( 'custom', '%Y-%m-%d %H:%i' )}<br />
                    {if $card.hidden}<strong style="color:#b42318;">Hidden</strong>{else}Visible{/if} &middot; node {$card.node_id}
                </p>
            </td>
        </tr>
        </table>
    </td></tr>
    <tr><td style="padding:0 24px 8px 24px;">
        <p style="margin:0 0 8px 0;font-size:14px;font-weight:bold;">Reports: {$card.members} of {$card.threshold} members</p>
        <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="font-size:13px;">
        {foreach $card.reasons as $r}
            <tr>
                <td width="110" style="padding:3px 8px 3px 0;color:#1f2933;">{$r.label|wash}</td>
                <td style="padding:3px 0;">
                    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#eef1f4;border-radius:4px;"><tr>
                        {if $r.percent|gt( 0 )}<td width="{$r.percent}%" style="background:{if and( $action, eq( $action.reason, $r.identifier ) )}#d64545{else}#7b93a8{/if};height:12px;border-radius:4px;font-size:0;line-height:0;">&nbsp;</td>{/if}
                        <td style="height:12px;font-size:0;line-height:0;">&nbsp;</td>
                    </tr></table>
                </td>
                <td width="32" align="right" style="padding:3px 0 3px 8px;font-weight:bold;">{$r.count}</td>
            </tr>
        {/foreach}
        </table>
    </td></tr>
    {if $action}
    <tr><td style="padding:12px 24px;">
        <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#fff5f5;border:1px solid #f5c2c2;border-radius:6px;font-size:13px;">
        <tr><td style="padding:10px 12px;">
            <strong>{$action_summary|wash}</strong><br />
            Action #{$action.id} &middot; {$action.status|wash} &middot; {$action.created|datetime( 'custom', '%Y-%m-%d %H:%i' )}
        </td></tr>
        </table>
    </td></tr>
    {/if}
    <tr><td style="padding:8px 24px 20px 24px;">
        {foreach $links as $link}
            <a href="{$link.url|wash}" style="display:inline-block;margin:0 6px 8px 0;padding:9px 14px;border-radius:6px;font-size:14px;font-weight:bold;text-decoration:none;{if eq( $link.operation, 'revert' )}background:#0b5cad;color:#ffffff;{elseif or( eq( $link.operation, 'trash' ), eq( $link.operation, 'disablesubmitter' ) )}background:#ffffff;color:#b42318;border:1px solid #b42318;{else}background:#ffffff;color:#0b5cad;border:1px solid #0b5cad;{/if}">{$link.label|wash}</a>
        {/foreach}
        <a href="{$card.url|wash}" style="display:inline-block;margin:0 6px 8px 0;padding:9px 14px;border-radius:6px;font-size:14px;text-decoration:none;color:#1f2933;border:1px solid #cbd2d9;">Open the story</a>
        {if $card.admin_url}<a href="{$card.admin_url|wash}" style="display:inline-block;margin:0 6px 8px 0;padding:9px 14px;border-radius:6px;font-size:14px;text-decoration:none;color:#1f2933;border:1px solid #cbd2d9;">Open in admin</a>{/if}
        {if $links}<p style="margin:8px 0 0 0;font-size:12px;color:#7b8794;">Each button opens a confirmation page; nothing changes until you press its button there, signed in as a moderator. Each link works once.</p>{/if}
    </td></tr>
    <tr><td style="padding:12px 24px;border-top:1px solid #e4e7eb;font-size:12px;color:#7b8794;">
        Sent {$sent|datetime( 'custom', '%Y-%m-%d %H:%i' )} by {$site_url|wash}{if $admin_list_url} &middot; <a href="{$admin_list_url|wash}" style="color:#7b8794;">all reports</a>{/if}
    </td></tr>
</table>
</td></tr>
</table>
</body>
</html>
