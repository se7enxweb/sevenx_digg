<?php
/**
 * File containing the DiggModerationReport class.
 *
 * @copyright Copyright (C) 1998 - 2026 7x and the Exponential Foundation. All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 * @package sevenx_digg
 */

/**
 * A member's report on a story (table digg_moderation_report, sql/diggmoderation-schema.sql). One open report per
 * member and story: reporting again changes the reason. Kept apart from the votes, which are information
 * collections of the vote attribute.
 */
class DiggModerationReport extends eZPersistentObject
{
    public static function definition()
    {
        return array(
            'fields' => array(
                'id' => array( 'name' => 'ID', 'datatype' => 'integer', 'default' => 0, 'required' => true ),
                'contentobject_id' => array( 'name' => 'ContentObjectID', 'datatype' => 'integer', 'default' => 0, 'required' => true ),
                'node_id' => array( 'name' => 'NodeID', 'datatype' => 'integer', 'default' => 0, 'required' => true ),
                'user_id' => array( 'name' => 'UserID', 'datatype' => 'integer', 'default' => 0, 'required' => true ),
                'reason' => array( 'name' => 'Reason', 'datatype' => 'string', 'default' => '', 'required' => true ),
                'created' => array( 'name' => 'Created', 'datatype' => 'integer', 'default' => 0, 'required' => true ),
                'action_id' => array( 'name' => 'ActionID', 'datatype' => 'integer', 'default' => 0, 'required' => true ) ),
            'keys' => array( 'id' ),
            'increment_key' => 'id',
            'class_name' => 'DiggModerationReport',
            'sort' => array( 'created' => 'desc' ),
            'name' => 'digg_moderation_report' );
    }

    /**
     * @param int $objectID
     * @param int $userID
     * @return DiggModerationReport|null the member's open report on the story
     */
    public static function fetchOpen( $objectID, $userID )
    {
        return eZPersistentObject::fetchObject( self::definition(), null,
            array( 'contentobject_id' => (int)$objectID, 'user_id' => (int)$userID, 'action_id' => 0 ) );
    }

    /**
     * @param int $objectID
     * @param int $actionID 0: the open reports
     * @return DiggModerationReport[]
     */
    public static function fetchByObject( $objectID, $actionID = 0 )
    {
        return eZPersistentObject::fetchObjectList( self::definition(), null,
            array( 'contentobject_id' => (int)$objectID, 'action_id' => (int)$actionID ), array( 'created' => 'asc' ) );
    }

    /**
     * @param int $objectID
     * @param int $actionID
     * @return array[] user_id, reason, created: what DiggModerationPolicy::tally() counts
     */
    public static function rows( $objectID, $actionID = 0 )
    {
        $rows = array();
        foreach ( self::fetchByObject( $objectID, $actionID ) as $report )
            $rows[] = array( 'user_id' => (int)$report->attribute( 'user_id' ), 'reason' => $report->attribute( 'reason' ),
                             'created' => (int)$report->attribute( 'created' ) );
        return $rows;
    }

    /**
     * Links the open reports of a story to the action they led to.
     *
     * @param int $objectID
     * @param int $actionID
     */
    public static function close( $objectID, $actionID )
    {
        eZDB::instance()->query( 'UPDATE digg_moderation_report SET action_id = ' . (int)$actionID .
                                 ' WHERE action_id = 0 AND contentobject_id = ' . (int)$objectID );
    }

    /**
     * @param int $userID
     */
    public static function removeByUser( $userID )
    {
        eZPersistentObject::removeObject( self::definition(), array( 'user_id' => (int)$userID ) );
    }
}
