<?php
/**
 * diggmoderation/confirm/<token>: the page an action link of a moderation mail opens.
 *
 * GET only shows: the story, the reports, what the button will do (mail scanners fetch links; nothing changes).
 * The button posts the form (with the form token of the signed-in session, ezformtoken). The operation runs when
 * the user holds diggmoderation/act, the link's signature verifies, it has not expired and it was not used before;
 * the link is spent only then, so an attempt without the right does not use it up.
 *
 * @copyright Copyright (C) 1998 - 2026 7x and the Exponential Foundation. All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 * @package sevenx_digg
 */

/** @var eZModule $Module */
$Module = $Params['Module'];
$token = isset( $Params['Token'] ) ? (string)$Params['Token'] : '';
$user = eZUser::currentUser();
$ini = DiggModerationService::ini();
$secret = (string)$ini->variable( 'TokenSettings', 'Secret' );

$check = DiggModerationToken::verify( $secret, $token );
$error = $check['error'];
$parsed = $check['token'];
$action = $parsed ? DiggModerationAction::fetch( $parsed['action_id'] ) : null;
if ( $error === DiggModerationToken::ERROR_NONE && ( !$action || (int)$action->attribute( 'node_id' ) !== $parsed['node_id'] ) )
    $error = DiggModerationToken::ERROR_MALFORMED;
if ( $error === DiggModerationToken::ERROR_NONE && ( new DiggModerationDBTokenStore() )->isSpent( $parsed['nonce'] ) )
    $error = DiggModerationToken::ERROR_USED;

$access = $user->hasAccessTo( 'diggmoderation', 'act' );
$canAct = $user->isRegistered() && $access['accessWord'] !== 'no';

$done = null;
if ( $error === DiggModerationToken::ERROR_NONE && $canAct && $Module->isCurrentAction( 'Confirm' ) )
{
    $consumed = DiggModerationToken::consume( $secret, $token, new DiggModerationDBTokenStore( $user->id() ) );
    if ( $consumed['error'] !== DiggModerationToken::ERROR_NONE )
        $error = $consumed['error'];
    else
    {
        $target = $Module->hasActionParameter( 'TargetNodeID' ) ? (int)$Module->actionParameter( 'TargetNodeID' ) : 0;
        $done = DiggModerationService::moderate( $action, $parsed['operation'], $target, $user );
        $action = DiggModerationAction::fetch( $parsed['action_id'] );
    }
}

$object = $action ? eZContentObject::fetch( (int)$action->attribute( 'contentobject_id' ) ) : null;
$tpl = eZTemplate::factory();
$tpl->setVariable( 'error', $error );
$tpl->setVariable( 'token', $token );
$tpl->setVariable( 'operation', $parsed ? $parsed['operation'] : '' );
$tpl->setVariable( 'operation_label', $parsed ? DiggModerationService::operationLabel( $parsed['operation'] ) : '' );
$tpl->setVariable( 'expiry', $parsed ? $parsed['expiry'] : 0 );
$tpl->setVariable( 'action', $action );
$tpl->setVariable( 'card', $object && $error !== DiggModerationToken::ERROR_SIGNATURE ? DiggModerationService::storyCard( $object, $action ) : null );
$tpl->setVariable( 'move_targets', $parsed && $parsed['operation'] === DiggModerationToken::OP_MOVE ? DiggModerationService::moveTargets() : array() );
$tpl->setVariable( 'can_act', $canAct );
$tpl->setVariable( 'is_logged_in', $user->isRegistered() );
$tpl->setVariable( 'done', $done );
$tpl->setVariable( 'admin_list_url', DiggModerationService::adminListURL() );

$Result = array();
$Result['content'] = $tpl->fetch( 'design:diggmoderation/confirm.tpl' );
$Result['path'] = array( array( 'url' => false, 'text' => 'Moderation' ) );
