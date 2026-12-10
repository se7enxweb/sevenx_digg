<?php
/**
 * File containing the DiggModerationService class.
 *
 * @copyright Copyright (C) 1998 - 2026 7x and the Exponential Foundation. All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 * @package sevenx_digg
 */

/**
 * Story moderation on a site: a member reports a story (diggmoderation/report), the reports are counted
 * (DiggModerationPolicy), at the threshold the winning reason's action is taken, and the moderator gets a mail with
 * signed links to a confirmation page (diggmoderation/confirm) where he can revert it or do something else.
 *
 * Every change of content goes through the kernel: the content operations move, hide and delete (to the trash), so
 * workflows, search index and caches follow as they do for an editor.
 */
class DiggModerationService
{
    const STATUS_OK = 'ok';
    const STATUS_DISABLED = 'disabled';
    const STATUS_ANONYMOUS = 'anonymous';
    const STATUS_NOT_FOUND = 'not_found';
    const STATUS_NOT_REPORTABLE = 'not_reportable';
    const STATUS_INVALID_REASON = 'invalid_reason';
    const STATUS_OWN_STORY = 'own_story';

    /**
     * @return eZINI
     */
    public static function ini()
    {
        return eZINI::instance( 'diggmoderation.ini' );
    }

    /**
     * @return bool
     */
    public static function isEnabled()
    {
        return self::ini()->variable( 'ModerationSettings', 'Moderation' ) === 'enabled';
    }

    /**
     * @param eZContentObject $object
     * @return bool whether stories of this class can be reported
     */
    public static function isReportable( $object )
    {
        return $object instanceof eZContentObject &&
               in_array( $object->attribute( 'class_identifier' ), self::ini()->variable( 'ModerationSettings', 'ClassList' ), true );
    }

    /**
     * The reasons with their labels, for the form and the mail.
     *
     * @param eZContentObject|null $object the labels come from its moderation attribute's options when it has one
     * @return array identifier => label
     */
    public static function reasonLabels( $object = null )
    {
        $ini = self::ini();
        $labels = array();
        foreach ( $ini->variable( 'ModerationSettings', 'ReasonList' ) as $reason )
            $labels[$reason] = $ini->hasVariable( 'Reason_' . $reason, 'Name' ) ? $ini->variable( 'Reason_' . $reason, 'Name' ) : $reason;
        $attributeIdentifier = $ini->variable( 'ModerationSettings', 'ReasonAttribute' );
        if ( $object instanceof eZContentObject && $attributeIdentifier )
        {
            $dataMap = $object->attribute( 'data_map' );
            if ( isset( $dataMap[$attributeIdentifier] ) )
            {
                $content = $dataMap[$attributeIdentifier]->attribute( 'class_content' );
                if ( is_array( $content ) && isset( $content['options'] ) && is_array( $content['options'] ) )
                {
                    foreach ( $content['options'] as $option )
                    {
                        if ( isset( $option['identifier'], $option['name'] ) && isset( $labels[$option['identifier']] ) )
                            $labels[$option['identifier']] = $option['name'];
                    }
                }
            }
        }
        return $labels;
    }

    /**
     * Stores a member's report, and takes the action when the reports reach the threshold.
     *
     * @param eZContentObject|null $object
     * @param string $reason
     * @param eZUser $user
     * @return array( 'status' => STATUS_, 'report' => DiggModerationReport|null, 'action' => DiggModerationAction|null )
     */
    public static function report( $object, $reason, eZUser $user )
    {
        $result = array( 'status' => self::STATUS_OK, 'report' => null, 'action' => null );
        $policy = DiggModerationPolicy::fromINI();
        if ( !self::isEnabled() )
            $result['status'] = self::STATUS_DISABLED;
        else if ( !$user->isRegistered() )
            $result['status'] = self::STATUS_ANONYMOUS;
        else if ( !$object instanceof eZContentObject || !$object->attribute( 'can_read' ) || !$object->attribute( 'main_node' ) )
            $result['status'] = self::STATUS_NOT_FOUND;
        else if ( !self::isReportable( $object ) )
            $result['status'] = self::STATUS_NOT_REPORTABLE;
        else if ( !$policy->isReason( $reason ) )
            $result['status'] = self::STATUS_INVALID_REASON;
        else if ( (int)$object->attribute( 'owner_id' ) === (int)$user->id() )
            $result['status'] = self::STATUS_OWN_STORY;
        if ( $result['status'] !== self::STATUS_OK )
            return $result;

        $reason = DiggModerationPolicy::normaliseReason( $reason );
        $objectID = (int)$object->attribute( 'id' );
        $db = eZDB::instance();
        $db->begin();
        $isFirst = !DiggModerationReport::fetchByObject( $objectID ) && !DiggModerationAction::fetchInForce( $objectID );
        $report = DiggModerationReport::fetchOpen( $objectID, $user->id() );
        if ( !$report )
            $report = new DiggModerationReport( array( 'contentobject_id' => $objectID, 'user_id' => (int)$user->id(), 'action_id' => 0 ) );
        $report->setAttribute( 'node_id', (int)$object->attribute( 'main_node_id' ) );
        $report->setAttribute( 'reason', $reason );
        $report->setAttribute( 'created', time() );
        $report->store();
        $db->commit();
        $result['report'] = $report;

        $tally = $policy->tally( DiggModerationReport::rows( $objectID ) );
        $winner = $policy->decide( $tally, (bool)DiggModerationAction::fetchInForce( $objectID ) );
        if ( $winner !== null )
        {
            $result['action'] = self::takeAction( $object, $winner, $policy, $tally );
            if ( $result['action'] )
                self::sendMail( $result['action'], $object, 'action' );
        }
        else if ( $isFirst && self::ini()->variable( 'MailSettings', 'FirstReportMail' ) === 'enabled' )
        {
            self::sendMail( null, $object, 'first_report', $tally );
        }
        return $result;
    }

    /**
     * Takes the action of a reason at the threshold and records it, with the open reports linked to it.
     *
     * @param eZContentObject $object
     * @param string $reason
     * @param DiggModerationPolicy $policy
     * @param array $tally
     * @return DiggModerationAction|null
     */
    protected static function takeAction( eZContentObject $object, $reason, DiggModerationPolicy $policy, array $tally )
    {
        $plan = $policy->actionFor( $reason );
        $node = $object->attribute( 'main_node' );
        if ( !$node )
            return null;
        $state = array( 'parent_node_id' => (int)$node->attribute( 'parent_node_id' ), 'hidden' => (bool)$node->attribute( 'is_hidden' ) );
        $previousURL = (string)$node->attribute( 'url_alias' );
        $done = false;
        switch ( $plan['action'] )
        {
            case DiggModerationPolicy::ACTION_MOVE:
            case DiggModerationPolicy::ACTION_DEMOTE:
                $done = self::moveNode( $node, $plan['target'] );
                break;
            case DiggModerationPolicy::ACTION_HIDE:
                $done = $state['hidden'] ? true : self::setHidden( $node, true );
                break;
        }
        $action = new DiggModerationAction( array(
            'contentobject_id' => (int)$object->attribute( 'id' ),
            'node_id' => (int)$node->attribute( 'node_id' ),
            'reason' => $reason,
            'action' => $done ? $plan['action'] : DiggModerationPolicy::ACTION_FLAG,
            'target_node_id' => $done ? (int)$plan['target'] : 0,
            'state' => json_encode( $state ),
            'counts' => json_encode( $tally ),
            'status' => $done ? DiggModerationAction::STATUS_DONE : DiggModerationAction::STATUS_FLAGGED,
            'created' => time(),
            'created_by' => 0,
            'changed' => time(),
            'changed_by' => 0 ) );
        $db = eZDB::instance();
        $db->begin();
        $action->store();
        DiggModerationReport::close( (int)$object->attribute( 'id' ), (int)$action->attribute( 'id' ) );
        $db->commit();
        eZDebug::writeNotice( 'Story ' . $object->attribute( 'id' ) . ' ' . $action->attribute( 'action' ) . ' (' . $reason . ', ' .
                              $tally['members'] . ' reports)', __METHOD__ );
        self::afterChange( $object, $state['parent_node_id'], $previousURL );
        return $action;
    }

    /**
     * Runs an operation of the mail's confirmation page or the admin view, as the signed-in moderator.
     *
     * @param DiggModerationAction $action the action the link or the button belongs to
     * @param string $operation one of the DiggModerationToken::OP_ constants
     * @param int $targetNodeID the category for OP_MOVE
     * @param eZUser $moderator
     * @return array( 'ok' => bool, 'message' => string, 'action' => DiggModerationAction|null the new record )
     */
    public static function moderate( DiggModerationAction $action, $operation, $targetNodeID, eZUser $moderator )
    {
        $object = eZContentObject::fetch( (int)$action->attribute( 'contentobject_id' ) );
        $node = $object ? $object->attribute( 'main_node' ) : null;
        if ( !$object || !$node )
            return array( 'ok' => false, 'message' => 'The story no longer exists (it may be in the trash).', 'action' => null );
        $state = array( 'parent_node_id' => (int)$node->attribute( 'parent_node_id' ), 'hidden' => (bool)$node->attribute( 'is_hidden' ) );
        $previousURL = (string)$node->attribute( 'url_alias' );
        $ok = false;
        $message = '';
        $newAction = $operation;
        switch ( $operation )
        {
            case DiggModerationToken::OP_REVERT:
                $ok = self::revert( $action, $node, $message );
                $newAction = null;
                break;
            case DiggModerationToken::OP_MOVE:
                if ( !in_array( (int)$targetNodeID, array_keys( self::moveTargets() ), true ) )
                    $message = 'That category is not one of the move targets.';
                else if ( (int)$targetNodeID === (int)$node->attribute( 'parent_node_id' ) )
                    $message = 'The story is already in that category.';
                else
                    $ok = self::moveNode( $node, (int)$targetNodeID );
                break;
            case DiggModerationToken::OP_HIDE:
                $ok = $state['hidden'] ? true : self::setHidden( $node, true );
                break;
            case DiggModerationToken::OP_UNHIDE:
                $ok = !$state['hidden'] ? true : self::setHidden( $node, false );
                break;
            case DiggModerationToken::OP_TRASH:
                $ok = self::trashNode( $node );
                break;
            case DiggModerationToken::OP_DISABLE_SUBMITTER:
                $ok = self::setSubmitterEnabled( $object, false, $message );
                break;
            default:
                $message = 'Unknown operation.';
        }
        if ( !$ok )
            return array( 'ok' => false, 'message' => $message !== '' ? $message : 'The operation did not succeed.', 'action' => null );

        $record = null;
        $db = eZDB::instance();
        $db->begin();
        if ( $newAction === null )
        {
            $action->setAttribute( 'status', DiggModerationAction::STATUS_REVERTED );
        }
        else
        {
            if ( $action->attribute( 'is_in_force' ) )
                $action->setAttribute( 'status', DiggModerationAction::STATUS_CLOSED );
            $record = new DiggModerationAction( array(
                'contentobject_id' => (int)$object->attribute( 'id' ),
                'node_id' => (int)$node->attribute( 'node_id' ),
                'reason' => $action->attribute( 'reason' ),
                'action' => $newAction,
                'target_node_id' => $operation === DiggModerationToken::OP_MOVE ? (int)$targetNodeID : 0,
                'state' => json_encode( $state ),
                'counts' => $action->attribute( 'counts' ),
                // the moderator decided: nothing waits for him any more, but the record can still be reverted
                'status' => DiggModerationAction::STATUS_DONE,
                'created' => time(),
                'created_by' => (int)$moderator->id(),
                'changed' => time(),
                'changed_by' => (int)$moderator->id() ) );
            $record->store();
        }
        $action->setAttribute( 'changed', time() );
        $action->setAttribute( 'changed_by', (int)$moderator->id() );
        $action->store();
        $db->commit();
        self::afterChange( $object, $state['parent_node_id'], $previousURL );
        return array( 'ok' => true, 'message' => $message, 'action' => $record );
    }

    /**
     * Undoes an action: a move goes back to the parent it came from, a hide is lifted, a disabled submitter is
     * enabled again. A story in the trash is restored from the admin's trash, not from here.
     *
     * @param DiggModerationAction $action
     * @param eZContentObjectTreeNode $node
     * @param string $message
     * @return bool
     */
    protected static function revert( DiggModerationAction $action, $node, &$message )
    {
        if ( $action->attribute( 'status' ) === DiggModerationAction::STATUS_REVERTED )
        {
            $message = 'This action was already reverted.';
            return false;
        }
        $state = $action->attribute( 'state_array' );
        switch ( $action->attribute( 'action' ) )
        {
            case DiggModerationPolicy::ACTION_MOVE:
            case DiggModerationPolicy::ACTION_DEMOTE:
            case DiggModerationToken::OP_MOVE:
                $parentID = isset( $state['parent_node_id'] ) ? (int)$state['parent_node_id'] : 0;
                if ( !$parentID || !eZContentObjectTreeNode::fetch( $parentID ) )
                {
                    $message = 'The category the story came from no longer exists.';
                    return false;
                }
                return $parentID === (int)$node->attribute( 'parent_node_id' ) ? true : self::moveNode( $node, $parentID );
            case DiggModerationPolicy::ACTION_HIDE:
            case DiggModerationToken::OP_HIDE:
                return ( !empty( $state['hidden'] ) || !$node->attribute( 'is_hidden' ) ) ? true : self::setHidden( $node, false );
            case DiggModerationToken::OP_UNHIDE:
                return ( empty( $state['hidden'] ) || $node->attribute( 'is_hidden' ) ) ? true : self::setHidden( $node, true );
            case DiggModerationToken::OP_DISABLE_SUBMITTER:
                $object = $node->attribute( 'object' );
                return self::setSubmitterEnabled( $object, true, $message );
            case DiggModerationToken::OP_TRASH:
                $message = 'A story in the trash is restored from the trash of the admin interface.';
                return false;
            case DiggModerationPolicy::ACTION_FLAG:
            default:
                // nothing was changed: the flag is cleared
                return true;
        }
    }

    /**
     * @return array node id => name: the categories a moderator can move a story to (the reasons' targets and the
     *               children of [MoveSettings] CategoriesNodeID)
     */
    public static function moveTargets()
    {
        $ini = self::ini();
        $targets = array();
        foreach ( $ini->variable( 'ModerationSettings', 'ReasonList' ) as $reason )
        {
            $id = $ini->hasVariable( 'Reason_' . $reason, 'MoveTargetNodeID' ) ? (int)$ini->variable( 'Reason_' . $reason, 'MoveTargetNodeID' ) : 0;
            $node = $id ? eZContentObjectTreeNode::fetch( $id ) : null;
            if ( $node )
                $targets[$id] = $node->attribute( 'name' );
        }
        $parentID = (int)$ini->variable( 'MoveSettings', 'CategoriesNodeID' );
        if ( $parentID )
        {
            $children = eZContentObjectTreeNode::subTreeByNodeID( array(
                'Depth' => 1, 'DepthOperator' => 'eq', 'Limitation' => array(), 'IgnoreVisibility' => true,
                'ClassFilterType' => 'include', 'ClassFilterArray' => $ini->variable( 'MoveSettings', 'CategoryClassList' ),
                'SortBy' => array( 'name', true ) ), $parentID );
            foreach ( $children ?: array() as $child )
                $targets[(int)$child->attribute( 'node_id' )] = $child->attribute( 'name' );
        }
        return $targets;
    }

    /**
     * @param eZContentObjectTreeNode $node
     * @param int $parentNodeID
     * @return bool
     */
    protected static function moveNode( $node, $parentNodeID )
    {
        $parent = eZContentObjectTreeNode::fetch( (int)$parentNodeID );
        if ( !$parent || (int)$parent->attribute( 'node_id' ) === (int)$node->attribute( 'node_id' ) )
            return false;
        if ( (int)$node->attribute( 'parent_node_id' ) === (int)$parentNodeID )
            return true;
        $result = eZOperationHandler::execute( 'content', 'move', array(
            'node_id' => (int)$node->attribute( 'node_id' ),
            'object_id' => (int)$node->attribute( 'contentobject_id' ),
            'new_parent_node_id' => (int)$parentNodeID ), null, true );
        $moved = eZContentObjectTreeNode::fetch( (int)$node->attribute( 'node_id' ) );
        return $moved && (int)$moved->attribute( 'parent_node_id' ) === (int)$parentNodeID;
    }

    /**
     * @param eZContentObjectTreeNode $node
     * @param bool $hidden
     * @return bool
     */
    protected static function setHidden( $node, $hidden )
    {
        // the hide operation toggles: only call it when the node is not already as wanted
        if ( (bool)$node->attribute( 'is_hidden' ) !== (bool)$hidden )
            eZOperationHandler::execute( 'content', 'hide', array( 'node_id' => (int)$node->attribute( 'node_id' ) ), null, true );
        $after = eZContentObjectTreeNode::fetch( (int)$node->attribute( 'node_id' ) );
        return $after && (bool)$after->attribute( 'is_hidden' ) === (bool)$hidden;
    }

    /**
     * @param eZContentObjectTreeNode $node
     * @return bool
     */
    protected static function trashNode( $node )
    {
        $nodeID = (int)$node->attribute( 'node_id' );
        eZOperationHandler::execute( 'content', 'delete', array( 'node_id_list' => array( $nodeID ), 'move_to_trash' => 1 ), null, true );
        return !eZContentObjectTreeNode::fetch( $nodeID );
    }

    /**
     * Disables or enables the account of the story's submitter, as the admin's user settings do. Administrators are
     * never disabled from here.
     *
     * @param eZContentObject $object the story
     * @param bool $enabled
     * @param string $message
     * @return bool
     */
    protected static function setSubmitterEnabled( $object, $enabled, &$message )
    {
        $ownerID = $object ? (int)$object->attribute( 'owner_id' ) : 0;
        $owner = $ownerID ? eZUser::fetch( $ownerID ) : null;
        $setting = $ownerID ? eZUserSetting::fetch( $ownerID ) : null;
        if ( !$owner || !$setting )
        {
            $message = 'The submitter has no user account.';
            return false;
        }
        if ( !$enabled )
        {
            $access = $owner->hasAccessTo( 'diggmoderation', 'act' );
            if ( $access['accessWord'] !== 'no' || $ownerID === (int)eZUser::currentUserID() )
            {
                $message = 'A moderator or administrator is not disabled from here.';
                return false;
            }
        }
        $setting->setAttribute( 'is_enabled', $enabled ? 1 : 0 );
        $setting->store();
        if ( !$enabled )
            eZUser::removeSessionData( $ownerID );
        eZContentCacheManager::clearContentCacheIfNeeded( $ownerID );
        return true;
    }

    /**
     * Makes a change visible: the story's views and lists, the list cache-blocks (keyed on the vote version, as a
     * vote does) and, with [ModerationSettings] LiteSpeedPurge, the LiteSpeed page cache.
     *
     * @param eZContentObject $object
     * @param int $previousParentNodeID the parent before a move (its listing changed too)
     * @param string $previousURL the story's address before a move
     */
    protected static function afterChange( eZContentObject $object, $previousParentNodeID = 0, $previousURL = '' )
    {
        eZContentCacheManager::clearContentCacheIfNeeded( (int)$object->attribute( 'id' ) );
        $expiry = eZExpiryHandler::instance();
        $expiry->setTimestamp( 'digg-vote-version', max( time(), (int)$expiry->getTimestamp( 'digg-vote-version', 0 ) + 1 ) );
        $expiry->store();
        if ( function_exists( 'opcache_invalidate' ) )
            opcache_invalidate( eZExpiryHandler::filePath(), true );
        $ini = self::ini();
        if ( !$ini->hasVariable( 'ModerationSettings', 'LiteSpeedPurge' ) ||
             $ini->variable( 'ModerationSettings', 'LiteSpeedPurge' ) !== 'enabled' )
            return;
        // the same purge set as after a vote: the story where it is now and where it was, every parent, the front
        // page and the site's listing pages and tags (sevenx_digg.ini [VoteSettings] LiteSpeedPurgePaths, ...Tags)
        $urls = array( '' );
        foreach ( array_merge( $object->attribute( 'assigned_nodes' ), $previousParentNodeID ? array( eZContentObjectTreeNode::fetch( $previousParentNodeID ) ) : array() ) as $node )
        {
            if ( !$node )
                continue;
            $urls[] = $node->attribute( 'url_alias' );
            foreach ( $node->attribute( 'path' ) as $parent )
                if ( (int)$parent->attribute( 'depth' ) > 1 )
                    $urls[] = $parent->attribute( 'url_alias' );
        }
        if ( $previousURL !== '' )
            $urls[] = $previousURL;
        $list = array();
        foreach ( $urls as $url )
        {
            $url = (string)$url;
            eZURI::transformURI( $url, false, 'relative' );
            $list[] = $url;
        }
        DiggVoteService::sendPurgeHeader( $list );
    }

    /**
     * The moderator's address.
     *
     * @return string
     */
    public static function receiver()
    {
        $receiver = trim( (string)self::ini()->variable( 'MailSettings', 'Receiver' ) );
        if ( $receiver === '' )
            $receiver = (string)eZINI::instance()->variable( 'MailSettings', 'AdminEmail' );
        return $receiver;
    }

    /**
     * The address of the site in the mail's links.
     *
     * @return string with scheme, without a trailing slash
     */
    public static function siteURL()
    {
        $url = trim( (string)self::ini()->variable( 'MailSettings', 'SiteURL' ) );
        if ( $url === '' )
            $url = 'https://' . eZINI::instance()->variable( 'SiteSettings', 'SiteURL' );
        return rtrim( $url, '/' );
    }

    /**
     * The confirmation links of an action's mail, one per operation that makes sense for it.
     *
     * @param DiggModerationAction|null $action null (first report mail): no action links
     * @param eZContentObjectTreeNode $node
     * @return array operation => URL
     */
    public static function actionLinks( $action, $node )
    {
        $ini = self::ini();
        $secret = (string)$ini->variable( 'TokenSettings', 'Secret' );
        if ( !$action || !DiggModerationToken::usableSecret( $secret ) || !$node )
            return array();
        $expiry = time() + max( 300, (int)$ini->variable( 'TokenSettings', 'TTL' ) );
        $operations = array();
        if ( $action->attribute( 'is_in_force' ) )
            $operations[] = DiggModerationToken::OP_REVERT;
        if ( self::moveTargets() )
            $operations[] = DiggModerationToken::OP_MOVE;
        $operations[] = $node->attribute( 'is_hidden' ) ? DiggModerationToken::OP_UNHIDE : DiggModerationToken::OP_HIDE;
        $operations[] = DiggModerationToken::OP_TRASH;
        $operations[] = DiggModerationToken::OP_DISABLE_SUBMITTER;
        $links = array();
        foreach ( $operations as $operation )
        {
            $token = DiggModerationToken::create( $secret, (int)$action->attribute( 'id' ), (int)$node->attribute( 'node_id' ), $operation, $expiry );
            if ( $token !== '' )
                $links[$operation] = self::siteURL() . '/diggmoderation/confirm/' . $token;
        }
        return $links;
    }

    /**
     * The label of an operation's button.
     *
     * @param string $operation
     * @return string
     */
    public static function operationLabel( $operation )
    {
        $labels = array(
            DiggModerationToken::OP_REVERT => 'Revert',
            DiggModerationToken::OP_MOVE => 'Move to category',
            DiggModerationToken::OP_HIDE => 'Hide',
            DiggModerationToken::OP_UNHIDE => 'Unhide',
            DiggModerationToken::OP_TRASH => 'Delete (to trash)',
            DiggModerationToken::OP_DISABLE_SUBMITTER => 'Disable submitter' );
        return isset( $labels[$operation] ) ? $labels[$operation] : $operation;
    }

    /**
     * What the mail and the pages show of a story and its reports.
     *
     * @param eZContentObject $object
     * @param DiggModerationAction|null $action
     * @param array|null $tally the open reports' counts when there is no action
     * @return array
     */
    public static function storyCard( eZContentObject $object, $action = null, $tally = null )
    {
        $policy = DiggModerationPolicy::fromINI();
        $node = $object->attribute( 'main_node' );
        if ( $tally === null )
            $tally = $action ? $action->attribute( 'count_array' ) : $policy->tally( DiggModerationReport::rows( (int)$object->attribute( 'id' ) ) );
        $labels = self::reasonLabels( $object );
        $reasons = array();
        $counts = isset( $tally['reasons'] ) && is_array( $tally['reasons'] ) ? $tally['reasons'] : array();
        foreach ( $labels as $reason => $label )
        {
            $count = isset( $counts[$reason] ) ? (int)$counts[$reason] : 0;
            $reasons[] = array( 'identifier' => $reason, 'label' => $label, 'count' => $count,
                                'percent' => $policy->barPercent( $count, $counts ) );
        }
        $owner = $object->attribute( 'owner' );
        $site = self::siteURL();
        $card = array(
            'object_id' => (int)$object->attribute( 'id' ),
            'node_id' => $node ? (int)$node->attribute( 'node_id' ) : 0,
            'title' => $object->attribute( 'name' ),
            'url' => $node ? $site . '/' . ltrim( $node->attribute( 'url_alias' ), '/' ) : $site,
            'category' => $node && $node->attribute( 'parent' ) ? $node->attribute( 'parent' )->attribute( 'name' ) : '',
            'hidden' => $node ? (bool)$node->attribute( 'is_hidden' ) : false,
            'submitter' => $owner ? $owner->attribute( 'name' ) : '',
            'published' => (int)$object->attribute( 'published' ),
            'thumbnail' => self::thumbnailURL( $object ),
            'members' => isset( $tally['members'] ) ? (int)$tally['members'] : 0,
            'threshold' => $policy->threshold(),
            'reasons' => $reasons,
            'admin_url' => '' );
        $adminURL = rtrim( trim( (string)self::ini()->variable( 'MailSettings', 'AdminURL' ) ), '/' );
        if ( $adminURL !== '' && $card['node_id'] )
            $card['admin_url'] = $adminURL . '/content/view/full/' . $card['node_id'];
        return $card;
    }

    /**
     * The address of the story's picture (the 'small' alias of its image, or of the image object it relates to), ''
     * when it has none.
     *
     * @param eZContentObject $object
     * @return string
     */
    protected static function thumbnailURL( eZContentObject $object )
    {
        $dataMap = $object->attribute( 'data_map' );
        if ( !isset( $dataMap['image'] ) || !$dataMap['image']->attribute( 'has_content' ) )
            return '';
        $attribute = $dataMap['image'];
        if ( $attribute->attribute( 'data_type_string' ) !== 'ezimage' )
        {
            $content = $attribute->attribute( 'content' );
            $relationID = 0;
            if ( $content instanceof eZContentObject )
                $relationID = (int)$content->attribute( 'id' );
            else if ( is_array( $content ) && isset( $content['relation_list'][0]['contentobject_id'] ) )
                $relationID = (int)$content['relation_list'][0]['contentobject_id'];
            $related = $relationID ? eZContentObject::fetch( $relationID ) : null;
            $relatedMap = $related ? $related->attribute( 'data_map' ) : array();
            if ( !isset( $relatedMap['image'] ) || $relatedMap['image']->attribute( 'data_type_string' ) !== 'ezimage' )
                return '';
            $attribute = $relatedMap['image'];
        }
        $alias = $attribute->attribute( 'content' )->attribute( 'small' );
        if ( !is_array( $alias ) || empty( $alias['url'] ) )
            return '';
        return self::siteURL() . '/' . ltrim( $alias['url'], '/' );
    }

    /**
     * Sends the moderator's mail: the action taken (with the action links), or the first report on a story.
     * multipart/alternative: an HTML part (design:diggmoderation/mail/action.tpl) and a text part
     * (design:diggmoderation/mail/action_text.tpl).
     *
     * @param DiggModerationAction|null $action
     * @param eZContentObject $object
     * @param string $kind 'action' or 'first_report'
     * @param array|null $tally
     * @return bool
     */
    public static function sendMail( $action, eZContentObject $object, $kind, $tally = null )
    {
        $receiver = self::receiver();
        if ( !eZMail::validate( $receiver ) )
        {
            eZDebug::writeWarning( 'No valid moderator address: no mail', __METHOD__ );
            return false;
        }
        $node = $object->attribute( 'main_node' );
        $card = self::storyCard( $object, $action, $tally );
        $links = array();
        foreach ( self::actionLinks( $action, $node ) as $operation => $url )
            $links[] = array( 'operation' => $operation, 'label' => self::operationLabel( $operation ), 'url' => $url );
        $actionInfo = null;
        if ( $action )
        {
            $target = (int)$action->attribute( 'target_node_id' ) ? eZContentObjectTreeNode::fetch( (int)$action->attribute( 'target_node_id' ) ) : null;
            $labels = self::reasonLabels( $object );
            $reason = $action->attribute( 'reason' );
            $actionInfo = array( 'id' => (int)$action->attribute( 'id' ), 'action' => $action->attribute( 'action' ),
                                 'status' => $action->attribute( 'status' ), 'reason' => $reason,
                                 'reason_label' => isset( $labels[$reason] ) ? $labels[$reason] : $reason,
                                 'target' => $target ? $target->attribute( 'name' ) : '',
                                 'created' => (int)$action->attribute( 'created' ) );
        }
        $siteName = (string)eZINI::instance()->variable( 'SiteSettings', 'SiteName' );
        // the subject names the site by its host (digg.one), short enough for a phone's list of mails
        $host = (string)parse_url( self::siteURL(), PHP_URL_HOST );
        $host = $host !== '' ? preg_replace( '/^www\./', '', $host ) : $siteName;
        $subject = $kind === 'action'
            ? sprintf( '%s moderation: %s: %s', $host, self::actionSummary( $actionInfo ), $card['title'] )
            : sprintf( '%s moderation: first report: %s', $host, $card['title'] );

        $tpl = eZTemplate::factory();
        foreach ( array( 'kind' => $kind, 'card' => $card, 'action' => $actionInfo, 'links' => $links, 'subject' => $subject,
                         'site_name' => $siteName, 'site_url' => self::siteURL(), 'admin_list_url' => self::adminListURL(),
                         'action_summary' => $actionInfo ? self::actionSummary( $actionInfo ) : '',
                         'sent' => time() ) as $name => $value )
            $tpl->setVariable( $name, $value );
        $html = $tpl->fetch( 'design:diggmoderation/mail/action.tpl' );
        $text = $tpl->fetch( 'design:diggmoderation/mail/action_text.tpl' );

        $mail = new eZMail();
        if ( method_exists( $mail, 'setCategory' ) )
            $mail->setCategory( 'admin' );
        $mail->setReceiver( $receiver );
        $mail->setSender( eZINI::instance()->variable( 'MailSettings', 'EmailSender' ) );
        $mail->setSubject( $subject );
        if ( class_exists( 'expMailTemplateBody' ) )
            expMailTemplateBody::setAlternative( $mail, trim( $text ) . "\n", $html );
        else
            $mail->setBody( $text );
        $sent = (bool)eZMailTransport::send( $mail );
        if ( !$sent )
            eZDebug::writeError( 'The moderation mail was not sent', __METHOD__ );
        return $sent;
    }

    /**
     * @param array|null $actionInfo
     * @return string e.g. "moved to Ads (spam)"
     */
    public static function actionSummary( $actionInfo )
    {
        if ( !$actionInfo )
            return '';
        $reason = $actionInfo['reason_label'];
        switch ( $actionInfo['action'] )
        {
            case DiggModerationPolicy::ACTION_MOVE:
            case DiggModerationPolicy::ACTION_DEMOTE:
                return 'moved to ' . $actionInfo['target'] . ' (' . $reason . ')';
            case DiggModerationPolicy::ACTION_HIDE:
                return 'hidden (' . $reason . ')';
            default:
                return 'flagged for review (' . $reason . ')';
        }
    }

    /**
     * @return string the admin view of reports, '' without [MailSettings] AdminURL
     */
    public static function adminListURL()
    {
        $adminURL = rtrim( trim( (string)self::ini()->variable( 'MailSettings', 'AdminURL' ) ), '/' );
        return $adminURL === '' ? '' : $adminURL . '/diggmoderation/list';
    }
}
