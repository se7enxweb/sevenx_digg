<?php
/**
 * File containing the DiggModerationAction class.
 *
 * @copyright Copyright (C) 1998 - 2026 7x and the Exponential Foundation. All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 * @package sevenx_digg
 */

/**
 * An action on a reported story (table digg_moderation_action): what was done, why, with which counts, and what is
 * needed to revert it.
 */
class DiggModerationAction extends eZPersistentObject
{
    const STATUS_DONE = 'done';
    const STATUS_FLAGGED = 'flagged';
    const STATUS_REVERTED = 'reverted';
    const STATUS_CLOSED = 'closed';

    public static function definition()
    {
        return array(
            'fields' => array(
                'id' => array( 'name' => 'ID', 'datatype' => 'integer', 'default' => 0, 'required' => true ),
                'contentobject_id' => array( 'name' => 'ContentObjectID', 'datatype' => 'integer', 'default' => 0, 'required' => true ),
                'node_id' => array( 'name' => 'NodeID', 'datatype' => 'integer', 'default' => 0, 'required' => true ),
                'reason' => array( 'name' => 'Reason', 'datatype' => 'string', 'default' => '', 'required' => true ),
                'action' => array( 'name' => 'Action', 'datatype' => 'string', 'default' => '', 'required' => true ),
                'target_node_id' => array( 'name' => 'TargetNodeID', 'datatype' => 'integer', 'default' => 0, 'required' => true ),
                'state' => array( 'name' => 'State', 'datatype' => 'text', 'default' => '', 'required' => false ),
                'counts' => array( 'name' => 'Counts', 'datatype' => 'text', 'default' => '', 'required' => false ),
                'status' => array( 'name' => 'Status', 'datatype' => 'string', 'default' => self::STATUS_DONE, 'required' => true ),
                'created' => array( 'name' => 'Created', 'datatype' => 'integer', 'default' => 0, 'required' => true ),
                'created_by' => array( 'name' => 'CreatedBy', 'datatype' => 'integer', 'default' => 0, 'required' => true ),
                'changed' => array( 'name' => 'Changed', 'datatype' => 'integer', 'default' => 0, 'required' => true ),
                'changed_by' => array( 'name' => 'ChangedBy', 'datatype' => 'integer', 'default' => 0, 'required' => true ) ),
            'keys' => array( 'id' ),
            'increment_key' => 'id',
            'function_attributes' => array( 'state_array' => 'stateArray', 'count_array' => 'countArray',
                                            'is_in_force' => 'isInForce' ),
            'class_name' => 'DiggModerationAction',
            'sort' => array( 'created' => 'desc' ),
            'name' => 'digg_moderation_action' );
    }

    /**
     * @param int $id
     * @return DiggModerationAction|null
     */
    public static function fetch( $id )
    {
        return eZPersistentObject::fetchObject( self::definition(), null, array( 'id' => (int)$id ) );
    }

    /**
     * @param int $objectID
     * @return DiggModerationAction|null the action in force on the story (done or flagged), the newest
     */
    public static function fetchInForce( $objectID )
    {
        $list = eZPersistentObject::fetchObjectList( self::definition(), null,
            array( 'contentobject_id' => (int)$objectID, 'status' => array( array( self::STATUS_DONE, self::STATUS_FLAGGED ) ) ),
            array( 'id' => 'desc' ), array( 'offset' => 0, 'length' => 1 ) );
        return $list ? $list[0] : null;
    }

    /**
     * @param int $offset
     * @param int $limit
     * @return DiggModerationAction[]
     */
    public static function fetchList( $offset = 0, $limit = 50 )
    {
        return eZPersistentObject::fetchObjectList( self::definition(), null, null, array( 'id' => 'desc' ),
                                                    array( 'offset' => (int)$offset, 'length' => (int)$limit ) );
    }

    /**
     * @param int $objectID
     * @return DiggModerationAction[]
     */
    public static function fetchByObject( $objectID )
    {
        return eZPersistentObject::fetchObjectList( self::definition(), null, array( 'contentobject_id' => (int)$objectID ),
                                                    array( 'id' => 'desc' ) );
    }

    public function stateArray()
    {
        $state = json_decode( (string)$this->attribute( 'state' ), true );
        return is_array( $state ) ? $state : array();
    }

    public function countArray()
    {
        $counts = json_decode( (string)$this->attribute( 'counts' ), true );
        return is_array( $counts ) ? $counts : array();
    }

    public function isInForce()
    {
        return in_array( $this->attribute( 'status' ), array( self::STATUS_DONE, self::STATUS_FLAGGED ), true );
    }
}
