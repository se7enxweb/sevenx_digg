<?php
/**
 * File containing the ezjscServerFunctionsDigg class.
 *
 * @copyright Copyright (C) 1998 - 2026 7x and the Exponential Foundation. All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 * @package sevenx_digg
 */

/**
 * The AJAX vote of ezjscore: ezjscore/call/digg::vote and digg::state (ezjscore.ini [ezjscServer_digg]).
 *
 * javascript/digg_vote.js posts the story's own vote form (its fields, the option radio, ContentObjectID) with
 * ezjscServer_function_arguments=digg::vote and gets back JSON: ok, status, dugg, count, message. The vote is
 * checked, stored and made visible by DiggVoteService, the code the form post to contextual/action uses, so both
 * ways follow the same rules (anonymous voters by session, collect.ini, read access, the LiteSpeed purge).
 * A vote is only taken from a POST; ezformtoken checks a signed-in user's token on it as on every post.
 */
class ezjscServerFunctionsDigg extends ezjscServerFunctions
{
    /**
     * digg::vote: store the posted vote and answer with the new state.
     *
     * @param array $args unused (the vote comes from the posted form fields)
     * @return array
     */
    public static function vote( $args )
    {
        return self::handleVote( isset( $_SERVER['REQUEST_METHOD'] ) ? $_SERVER['REQUEST_METHOD'] : 'GET', $_POST, new DiggVoteServiceAdapter() );
    }

    /**
     * digg::state::<objectID>: the count and the reader's state, without voting.
     *
     * @param array $args the object id
     * @return array
     */
    public static function state( $args )
    {
        return self::handleState( isset( $args[0] ) ? $args[0] : null, new DiggVoteServiceAdapter() );
    }

    /**
     * The vote request, with the service as a parameter so it is tested without a database.
     *
     * @param string $method the HTTP method
     * @param array $post the posted fields
     * @param object $service vote( objectID, post ) and result( status ) as DiggVoteServiceAdapter
     * @return array
     */
    public static function handleVote( $method, array $post, $service )
    {
        if ( strtoupper( (string)$method ) !== 'POST' )
            return $service->result( DiggVoteService::STATUS_INVALID );
        $objectID = isset( $post['ContentObjectID'] ) && is_scalar( $post['ContentObjectID'] ) ? (string)$post['ContentObjectID'] : '';
        if ( !ctype_digit( $objectID ) || (int)$objectID <= 0 )
            return $service->result( DiggVoteService::STATUS_NOT_FOUND );
        return $service->vote( (int)$objectID, $post );
    }

    /**
     * @param mixed $objectID
     * @param object $service state( objectID ) and result( status ) as DiggVoteServiceAdapter
     * @return array
     */
    public static function handleState( $objectID, $service )
    {
        $objectID = is_scalar( $objectID ) ? (string)$objectID : '';
        if ( !ctype_digit( $objectID ) || (int)$objectID <= 0 )
            return $service->result( DiggVoteService::STATUS_NOT_FOUND );
        return $service->state( (int)$objectID );
    }

    /**
     * Not cached by the browser or a proxy: a vote is per user.
     */
    public static function getCacheTime( $functionName )
    {
        return -1;
    }
}
