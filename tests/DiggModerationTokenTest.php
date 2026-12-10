<?php
/**
 * DiggModerationToken: signing, checking, expiry and single use of the moderation mail's action links.
 */
class DiggModerationTokenArrayStore implements DiggModerationTokenStore
{
    public $spent = array();

    public function spend( $nonce, $expiry )
    {
        if ( isset( $this->spent[$nonce] ) )
            return false;
        $this->spent[$nonce] = $expiry;
        return true;
    }

    public function isSpent( $nonce )
    {
        return isset( $this->spent[$nonce] );
    }
}

class DiggModerationTokenTest
{
    const SECRET = '0123456789abcdef0123456789abcdef-test';
    const NONCE = '00112233445566778899aabbccddeeff';

    public static function testACreatedTokenVerifies()
    {
        $token = DiggModerationToken::create( self::SECRET, 12, 18207, 'revert', 2000000000, self::NONCE );
        $r = DiggModerationToken::verify( self::SECRET, $token, 1900000000 );
        digg_assert_same( '', $r['error'] );
        digg_assert_same( 12, $r['token']['action_id'] );
        digg_assert_same( 18207, $r['token']['node_id'] );
        digg_assert_same( 'revert', $r['token']['operation'] );
        digg_assert_same( 1, preg_match( '/^[0-9a-z.]+$/', $token ) );
    }

    public static function testAChangedPartFailsTheSignature()
    {
        $token = DiggModerationToken::create( self::SECRET, 12, 18207, 'revert', 2000000000, self::NONCE );
        foreach ( array( str_replace( '12.18207.revert', '13.18207.revert', $token ),
                         str_replace( '.revert.', '.trash.', $token ),
                         str_replace( '18207', '18208', $token ),
                         str_replace( '.2000000000.', '.2000000001.', $token ) ) as $forged )
            digg_assert_same( 'signature', DiggModerationToken::verify( self::SECRET, $forged, 1900000000 )['error'] );
        digg_assert_same( 'signature', DiggModerationToken::verify( self::SECRET . 'x', $token, 1900000000 )['error'] );
    }

    public static function testAnExpiredTokenFails()
    {
        $token = DiggModerationToken::create( self::SECRET, 1, 2, 'hide', 1000, self::NONCE );
        digg_assert_same( 'expired', DiggModerationToken::verify( self::SECRET, $token, 1001 )['error'] );
        digg_assert_same( '', DiggModerationToken::verify( self::SECRET, $token, 1000 )['error'] );
    }

    public static function testATokenWorksOnce()
    {
        $store = new DiggModerationTokenArrayStore();
        $token = DiggModerationToken::create( self::SECRET, 1, 2, 'unhide', 2000000000, self::NONCE );
        digg_assert_same( '', DiggModerationToken::consume( self::SECRET, $token, $store, 1900000000 )['error'] );
        digg_assert_same( 'used', DiggModerationToken::consume( self::SECRET, $token, $store, 1900000000 )['error'] );
    }

    public static function testAFailedCheckDoesNotSpendTheNonce()
    {
        $store = new DiggModerationTokenArrayStore();
        $token = DiggModerationToken::create( self::SECRET, 1, 2, 'trash', 1000, self::NONCE );
        digg_assert_same( 'expired', DiggModerationToken::consume( self::SECRET, $token, $store, 5000 )['error'] );
        digg_assert_same( false, $store->isSpent( self::NONCE ) );
    }

    public static function testNewTokensHaveDifferentNonces()
    {
        $a = DiggModerationToken::parse( DiggModerationToken::create( self::SECRET, 1, 2, 'revert', 2000000000 ) );
        $b = DiggModerationToken::parse( DiggModerationToken::create( self::SECRET, 1, 2, 'revert', 2000000000 ) );
        digg_assert_same( true, $a['nonce'] !== $b['nonce'] );
    }

    public static function testAShortOrMissingSecretSignsNothing()
    {
        digg_assert_same( '', DiggModerationToken::create( 'short', 1, 2, 'revert', 2000000000 ) );
        digg_assert_same( '', DiggModerationToken::create( '', 1, 2, 'revert', 2000000000 ) );
        digg_assert_same( 'no_secret', DiggModerationToken::verify( '', 'x', 1 )['error'] );
    }

    public static function testUnknownOperationsAndMalformedTokensAreRefused()
    {
        digg_assert_same( '', DiggModerationToken::create( self::SECRET, 1, 2, 'publish', 2000000000 ) );
        foreach ( array( '', 'abc', array( 'x' ), '1.2.revert.3.' . self::NONCE, '0.2.revert.3.' . self::NONCE . '.' . str_repeat( 'a', 64 ),
                         '1.2.publish.3.' . self::NONCE . '.' . str_repeat( 'a', 64 ), '1.2.revert.3.' . self::NONCE . '.' . str_repeat( 'A', 64 ) ) as $bad )
            digg_assert_same( 'malformed', DiggModerationToken::verify( self::SECRET, $bad, 1 )['error'] );
    }
}
