<?php
/**
 * File containing the DiggVoteServiceAdapter class.
 *
 * @copyright Copyright (C) 1998 - 2026 7x and the Exponential Foundation. All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 * @package sevenx_digg
 */

/**
 * DiggVoteService for one request: what ezjscServerFunctionsDigg calls. Separate so the function class can be tested
 * with a fake.
 */
class DiggVoteServiceAdapter
{
    public function vote( $objectID, array $post )
    {
        $object = eZContentObject::fetch( (int)$objectID );
        $check = DiggVoteService::check( $object );
        if ( $check['status'] !== DiggVoteService::STATUS_OK )
            return DiggVoteService::result( $check['status'], $object ? DiggVoteService::state( $object ) : null );
        $attribute = DiggVoteService::voteAttribute( $object );
        $option = DiggVoteService::optionFromInput( $post, $attribute ? $attribute->attribute( 'id' ) : null );
        $stored = DiggVoteService::store( $object, $check['collection'], eZHTTPTool::instance() );
        if ( !$stored['stored'] )
            return DiggVoteService::result( DiggVoteService::STATUS_INVALID, DiggVoteService::state( $object ), $option );
        DiggVoteService::afterVote( $object, $check['user'] );
        return DiggVoteService::result( DiggVoteService::STATUS_OK, DiggVoteService::state( $object ), $option );
    }

    public function state( $objectID )
    {
        $object = eZContentObject::fetch( (int)$objectID );
        if ( !$object || !$object->attribute( 'can_read' ) )
            return DiggVoteService::result( DiggVoteService::STATUS_NOT_FOUND );
        return DiggVoteService::result( DiggVoteService::STATUS_OK, DiggVoteService::state( $object ) );
    }

    public function result( $status )
    {
        return DiggVoteService::result( $status );
    }
}
