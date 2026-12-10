<?php
/**
 * diggmoderation/report: a member reports a story (POST from the story's "Moderation" form). The form token of
 * ezformtoken protects the post; a visitor who is not signed in is asked to sign in.
 *
 * @copyright Copyright (C) 1998 - 2026 7x and the Exponential Foundation. All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 * @package sevenx_digg
 */

/** @var eZModule $Module */
$Module = $Params['Module'];
$http = eZHTTPTool::instance();
$user = eZUser::currentUser();

if ( !$Module->isCurrentAction( 'Report' ) )
    return $Module->redirectTo( '/' );

$object = eZContentObject::fetch( (int)$Module->actionParameter( 'ContentObjectID' ) );
$reason = $Module->hasActionParameter( 'Reason' ) ? $Module->actionParameter( 'Reason' ) : '';
$result = DiggModerationService::report( $object, is_string( $reason ) ? $reason : '', $user );

$node = $object instanceof eZContentObject && $object->attribute( 'can_read' ) ? $object->attribute( 'main_node' ) : null;
$tpl = eZTemplate::factory();
$tpl->setVariable( 'status', $result['status'] );
$tpl->setVariable( 'node', $node );
$tpl->setVariable( 'reason', DiggModerationPolicy::normaliseReason( $reason ) );
$tpl->setVariable( 'reason_labels', DiggModerationService::reasonLabels( $object instanceof eZContentObject ? $object : null ) );

$Result = array();
$Result['content'] = $tpl->fetch( 'design:diggmoderation/report.tpl' );
$Result['path'] = array( array( 'url' => false, 'text' => 'Moderation' ) );
