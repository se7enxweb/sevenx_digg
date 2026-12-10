<?php
/**
 * diggmoderation/list (admin, diggmoderation/act): the actions taken, newest first, with the stories that have open
 * reports below the threshold, and buttons to revert or change them.
 *
 * @copyright Copyright (C) 1998 - 2026 7x and the Exponential Foundation. All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 * @package sevenx_digg
 */

/** @var eZModule $Module */
$Module = $Params['Module'];
$offset = isset( $Params['Offset'] ) ? max( 0, (int)$Params['Offset'] ) : 0;
$limit = 25;
$user = eZUser::currentUser();
$message = null;

if ( $Module->isCurrentAction( 'Operation' ) )
{
    $action = DiggModerationAction::fetch( (int)$Module->actionParameter( 'ActionID' ) );
    $operation = (string)$Module->actionParameter( 'Operation' );
    $target = $Module->hasActionParameter( 'TargetNodeID' ) ? (int)$Module->actionParameter( 'TargetNodeID' ) : 0;
    if ( !$action || !in_array( $operation, DiggModerationToken::operations(), true ) )
        $message = array( 'ok' => false, 'message' => 'Unknown action or operation.' );
    else
        $message = DiggModerationService::moderate( $action, $operation, $target, $user );
}

$rows = array();
foreach ( DiggModerationAction::fetchList( $offset, $limit ) as $action )
{
    $object = eZContentObject::fetch( (int)$action->attribute( 'contentobject_id' ) );
    $target = (int)$action->attribute( 'target_node_id' ) ? eZContentObjectTreeNode::fetch( (int)$action->attribute( 'target_node_id' ) ) : null;
    $moderator = (int)$action->attribute( 'created_by' ) ? eZContentObject::fetch( (int)$action->attribute( 'created_by' ) ) : null;
    $rows[] = array( 'action' => $action,
                     'card' => $object ? DiggModerationService::storyCard( $object, $action ) : null,
                     'target' => $target ? $target->attribute( 'name' ) : '',
                     'by' => $moderator ? $moderator->attribute( 'name' ) : '' );
}

$open = array();
$db = eZDB::instance();
foreach ( $db->arrayQuery( 'SELECT contentobject_id, COUNT(*) AS reports, MAX(created) AS last FROM digg_moderation_report ' .
                           'WHERE action_id = 0 GROUP BY contentobject_id ORDER BY last DESC', array( 'offset' => 0, 'limit' => 50 ) ) as $row )
{
    $object = eZContentObject::fetch( (int)$row['contentobject_id'] );
    if ( $object )
        $open[] = array( 'card' => DiggModerationService::storyCard( $object ), 'last' => (int)$row['last'] );
}
$total = $db->arrayQuery( 'SELECT COUNT(*) AS n FROM digg_moderation_action' );

$tpl = eZTemplate::factory();
$tpl->setVariable( 'rows', $rows );
$tpl->setVariable( 'open', $open );
$tpl->setVariable( 'message', $message );
$tpl->setVariable( 'offset', $offset );
$tpl->setVariable( 'limit', $limit );
$tpl->setVariable( 'total', $total ? (int)$total[0]['n'] : 0 );
$tpl->setVariable( 'move_targets', DiggModerationService::moveTargets() );
$tpl->setVariable( 'operations', array( DiggModerationToken::OP_HIDE => DiggModerationService::operationLabel( DiggModerationToken::OP_HIDE ),
                                        DiggModerationToken::OP_UNHIDE => DiggModerationService::operationLabel( DiggModerationToken::OP_UNHIDE ),
                                        DiggModerationToken::OP_TRASH => DiggModerationService::operationLabel( DiggModerationToken::OP_TRASH ),
                                        DiggModerationToken::OP_DISABLE_SUBMITTER => DiggModerationService::operationLabel( DiggModerationToken::OP_DISABLE_SUBMITTER ) ) );

$Result = array();
$Result['content'] = $tpl->fetch( 'design:diggmoderation/list.tpl' );
$Result['path'] = array( array( 'url' => false, 'text' => 'Story moderation' ) );
