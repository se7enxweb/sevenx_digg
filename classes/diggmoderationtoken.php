<?php
/**
 * File containing the DiggModerationToken class.
 *
 * @copyright Copyright (C) 1998 - 2026 7x and the Exponential Foundation. All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 * @package sevenx_digg
 */

/**
 * The signed action links of a moderation mail.
 *
 * A token names one action record, the story's node, one operation, an expiry time and a random nonce, and carries
 * an HMAC-SHA256 of them under the site's secret ([TokenSettings] Secret). It is written into the link as
 * "<action id>.<node id>.<operation>.<expiry>.<nonce>.<signature>", which needs no escaping in a path.
 *
 * A token alone changes nothing. The link opens a confirmation page (GET never changes anything, so a mail scanner
 * that fetches every link does no harm); the page's button posts the form, with the form token of a signed-in
 * session, and the operation runs only when the token verifies, has not expired, has not been used (the nonce is
 * spent through DiggModerationTokenStore) and the signed-in user holds diggmoderation/act.
 */
class DiggModerationToken
{
    const VERSION = 'v1';

    const OP_REVERT = 'revert';
    const OP_MOVE = 'move';
    const OP_HIDE = 'hide';
    const OP_UNHIDE = 'unhide';
    const OP_TRASH = 'trash';
    const OP_DISABLE_SUBMITTER = 'disablesubmitter';

    const ERROR_NONE = '';
    const ERROR_MALFORMED = 'malformed';
    const ERROR_SIGNATURE = 'signature';
    const ERROR_EXPIRED = 'expired';
    const ERROR_USED = 'used';
    const ERROR_NO_SECRET = 'no_secret';

    /**
     * @return string[] the operations a link can carry
     */
    public static function operations()
    {
        return array( self::OP_REVERT, self::OP_MOVE, self::OP_HIDE, self::OP_UNHIDE, self::OP_TRASH, self::OP_DISABLE_SUBMITTER );
    }

    /**
     * @param string $secret
     * @return bool whether the secret is long enough to sign with
     */
    public static function usableSecret( $secret )
    {
        return is_string( $secret ) && strlen( $secret ) >= 32;
    }

    /**
     * @param string $secret
     * @param int $actionID
     * @param int $nodeID
     * @param string $operation
     * @param int $expiry unix time
     * @param string|null $nonce 32 hex characters; null: a new random one
     * @return string the token, '' when the secret or the operation is not usable
     */
    public static function create( $secret, $actionID, $nodeID, $operation, $expiry, $nonce = null )
    {
        if ( !self::usableSecret( $secret ) || !in_array( $operation, self::operations(), true ) )
            return '';
        if ( $nonce === null )
            $nonce = bin2hex( random_bytes( 16 ) );
        $parts = array( (int)$actionID, (int)$nodeID, $operation, (int)$expiry, $nonce );
        return implode( '.', $parts ) . '.' . self::signature( $secret, $parts );
    }

    /**
     * @param string $secret
     * @param array $parts action id, node id, operation, expiry, nonce
     * @return string
     */
    protected static function signature( $secret, array $parts )
    {
        return hash_hmac( 'sha256', self::VERSION . '|' . implode( '|', $parts ), $secret );
    }

    /**
     * Reads a token without checking its signature.
     *
     * @param mixed $token
     * @return array|null action_id, node_id, operation, expiry, nonce, signature; null when it is not a token
     */
    public static function parse( $token )
    {
        if ( !is_string( $token ) || strlen( $token ) > 200 )
            return null;
        if ( !preg_match( '/^([1-9][0-9]{0,9})\.([1-9][0-9]{0,9})\.([a-z]{1,20})\.([0-9]{1,12})\.([0-9a-f]{32})\.([0-9a-f]{64})$/', $token, $m ) )
            return null;
        if ( !in_array( $m[3], self::operations(), true ) )
            return null;
        return array( 'action_id' => (int)$m[1], 'node_id' => (int)$m[2], 'operation' => $m[3],
                      'expiry' => (int)$m[4], 'nonce' => $m[5], 'signature' => $m[6] );
    }

    /**
     * Checks a token's form, signature and expiry. Does not spend it.
     *
     * @param string $secret
     * @param mixed $token
     * @param int|null $now
     * @return array( 'error' => one of the ERROR_ constants, 'token' => parse() result or null )
     */
    public static function verify( $secret, $token, $now = null )
    {
        if ( !self::usableSecret( $secret ) )
            return array( 'error' => self::ERROR_NO_SECRET, 'token' => null );
        $parsed = self::parse( $token );
        if ( !$parsed )
            return array( 'error' => self::ERROR_MALFORMED, 'token' => null );
        $expected = self::signature( $secret, array( $parsed['action_id'], $parsed['node_id'], $parsed['operation'],
                                                     $parsed['expiry'], $parsed['nonce'] ) );
        if ( !hash_equals( $expected, $parsed['signature'] ) )
            return array( 'error' => self::ERROR_SIGNATURE, 'token' => null );
        if ( $parsed['expiry'] < ( $now === null ? time() : (int)$now ) )
            return array( 'error' => self::ERROR_EXPIRED, 'token' => $parsed );
        return array( 'error' => self::ERROR_NONE, 'token' => $parsed );
    }

    /**
     * Verifies a token and spends its nonce: a second use of the same link fails with ERROR_USED.
     *
     * @param string $secret
     * @param mixed $token
     * @param DiggModerationTokenStore $store
     * @param int|null $now
     * @return array as verify()
     */
    public static function consume( $secret, $token, DiggModerationTokenStore $store, $now = null )
    {
        $result = self::verify( $secret, $token, $now );
        if ( $result['error'] !== self::ERROR_NONE )
            return $result;
        if ( !$store->spend( $result['token']['nonce'], $result['token']['expiry'] ) )
            $result['error'] = self::ERROR_USED;
        return $result;
    }
}

/**
 * Where the spent nonces of action links are kept.
 */
interface DiggModerationTokenStore
{
    /**
     * Marks a nonce as used.
     *
     * @param string $nonce
     * @param int $expiry the token's expiry (a nonce may be forgotten after it)
     * @return bool true the first time, false when it was used before
     */
    public function spend( $nonce, $expiry );

    /**
     * @param string $nonce
     * @return bool whether the nonce was used
     */
    public function isSpent( $nonce );
}
