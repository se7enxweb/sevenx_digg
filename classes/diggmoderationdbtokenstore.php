<?php
/**
 * File containing the DiggModerationDBTokenStore class.
 *
 * @copyright Copyright (C) 1998 - 2026 7x and the Exponential Foundation. All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 * @package sevenx_digg
 */

/**
 * The spent nonces of the mail's action links in table digg_moderation_token. The nonce is the primary key, so two
 * requests with the same link cannot both spend it: the second insert fails.
 */
class DiggModerationDBTokenStore implements DiggModerationTokenStore
{
    /** @var int */
    protected $userID;

    /**
     * @param int $userID the user who spends the nonces
     */
    public function __construct( $userID = 0 )
    {
        $this->userID = (int)$userID;
    }

    public function spend( $nonce, $expiry )
    {
        if ( !is_string( $nonce ) || !preg_match( '/^[0-9a-f]{32}$/', $nonce ) )
            return false;
        $db = eZDB::instance();
        if ( $this->isSpent( $nonce ) )
            return false;
        // a second request with the same nonce between the check above and here fails on the primary key: the query
        // returns false
        $ok = $db->query( "INSERT INTO digg_moderation_token ( nonce, expiry, used, user_id ) VALUES ( '" .
                          $db->escapeString( $nonce ) . "', " . (int)$expiry . ', ' . time() . ', ' . $this->userID . ' )' );
        // expired nonces can never be used again anyway
        $db->query( 'DELETE FROM digg_moderation_token WHERE expiry < ' . ( time() - 86400 ) );
        return (bool)$ok;
    }

    public function isSpent( $nonce )
    {
        if ( !is_string( $nonce ) || !preg_match( '/^[0-9a-f]{32}$/', $nonce ) )
            return true;
        $db = eZDB::instance();
        $rows = $db->arrayQuery( "SELECT nonce FROM digg_moderation_token WHERE nonce = '" . $db->escapeString( $nonce ) . "'" );
        return !empty( $rows );
    }
}
