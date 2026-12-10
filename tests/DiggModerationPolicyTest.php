<?php
/**
 * DiggModerationPolicy: counting reports, the threshold, the winning reason and the action of a reason.
 */
class DiggModerationPolicyTest
{
    protected static function policy( $threshold = 4 )
    {
        return new DiggModerationPolicy( $threshold, array( 'spam', 'inappropriate', 'offtopic', 'poorquality' ), array(
            'spam' => array( 'action' => 'move', 'target' => 9094 ),
            'inappropriate' => array( 'action' => 'hide', 'target' => 55 ),
            'offtopic' => array( 'action' => 'flag', 'target' => 0 ),
            'poorquality' => array( 'action' => 'demote', 'target' => 0 ) ) );
    }

    protected static function reports( array $pairs )
    {
        $rows = array();
        $t = 1000;
        foreach ( $pairs as $pair )
            $rows[] = array( 'user_id' => $pair[0], 'reason' => $pair[1], 'created' => isset( $pair[2] ) ? $pair[2] : $t++ );
        return $rows;
    }

    public static function testThreeMembersAreBelowTheThreshold()
    {
        $p = self::policy();
        $tally = $p->tally( self::reports( array( array( 1, 'spam' ), array( 2, 'spam' ), array( 3, 'spam' ) ) ) );
        digg_assert_same( 3, $tally['members'] );
        digg_assert_same( null, $p->decide( $tally, false ) );
    }

    public static function testFourDifferentMembersReachTheThreshold()
    {
        $p = self::policy();
        $tally = $p->tally( self::reports( array( array( 1, 'spam' ), array( 2, 'spam' ), array( 3, 'spam' ), array( 4, 'spam' ) ) ) );
        digg_assert_same( 'spam', $p->decide( $tally, false ) );
    }

    public static function testOneMemberCountsOnceWithHisLastReason()
    {
        $p = self::policy();
        $tally = $p->tally( self::reports( array( array( 1, 'spam', 10 ), array( 1, 'offtopic', 20 ), array( 1, 'spam', 15 ),
                                                  array( 2, 'spam' ), array( 3, 'spam' ) ) ) );
        digg_assert_same( 3, $tally['members'] );
        digg_assert_same( 1, $tally['reasons']['offtopic'] );
        digg_assert_same( 2, $tally['reasons']['spam'] );
        digg_assert_same( null, $p->decide( $tally, false ) );
    }

    public static function testAnonymousAndUnknownReasonsDoNotCount()
    {
        $p = self::policy();
        $tally = $p->tally( self::reports( array( array( 0, 'spam' ), array( 1, 'nonsense' ), array( 2, 'SPAM ' ), array( -3, 'spam' ) ) ) );
        digg_assert_same( 1, $tally['members'] );
        digg_assert_same( 1, $tally['reasons']['spam'] );
    }

    public static function testMixedReasonsActOnTheMajority()
    {
        $p = self::policy();
        $tally = $p->tally( self::reports( array( array( 1, 'offtopic' ), array( 2, 'inappropriate' ), array( 3, 'inappropriate' ),
                                                  array( 4, 'poorquality' ) ) ) );
        digg_assert_same( 'inappropriate', $p->decide( $tally, false ) );
    }

    public static function testATieGoesToTheReasonListedFirst()
    {
        $p = self::policy();
        $tally = $p->tally( self::reports( array( array( 1, 'offtopic' ), array( 2, 'offtopic' ), array( 3, 'spam' ), array( 4, 'spam' ) ) ) );
        digg_assert_same( 'spam', $p->decide( $tally, false ) );
        $p2 = new DiggModerationPolicy( 4, array( 'offtopic', 'spam' ) );
        digg_assert_same( 'offtopic', $p2->decide( $p2->tally( self::reports( array( array( 1, 'spam' ), array( 2, 'spam' ), array( 3, 'offtopic' ), array( 4, 'offtopic' ) ) ) ), false ) );
    }

    public static function testNothingHappensWhileAnActionIsInForce()
    {
        $p = self::policy();
        $tally = $p->tally( self::reports( array( array( 1, 'spam' ), array( 2, 'spam' ), array( 3, 'spam' ), array( 4, 'spam' ), array( 5, 'spam' ) ) ) );
        digg_assert_same( null, $p->decide( $tally, true ) );
    }

    public static function testTheThresholdIsConfigurableAndAtLeastOne()
    {
        $p = self::policy( 2 );
        digg_assert_same( 'spam', $p->decide( $p->tally( self::reports( array( array( 1, 'spam' ), array( 2, 'spam' ) ) ) ), false ) );
        digg_assert_same( 1, self::policy( 0 )->threshold() );
        digg_assert_same( 1, self::policy( -5 )->threshold() );
    }

    public static function testActionsOfTheReasons()
    {
        $p = self::policy();
        digg_assert_same( array( 'action' => 'move', 'target' => 9094 ), $p->actionFor( 'spam' ) );
        digg_assert_same( array( 'action' => 'hide', 'target' => 0 ), $p->actionFor( 'inappropriate' ) );
        digg_assert_same( array( 'action' => 'flag', 'target' => 0 ), $p->actionFor( 'offtopic' ) );
    }

    public static function testAMoveOrDemoteWithoutTargetIsAFlag()
    {
        $p = self::policy();
        digg_assert_same( array( 'action' => 'flag', 'target' => 0 ), $p->actionFor( 'poorquality' ) );
        $p2 = new DiggModerationPolicy( 4, array( 'spam' ), array( 'spam' => array( 'action' => 'move', 'target' => '' ) ) );
        digg_assert_same( 'flag', $p2->actionFor( 'spam' )['action'] );
    }

    public static function testAnUnknownActionOrReasonIsAFlag()
    {
        $p = new DiggModerationPolicy( 4, array( 'spam' ), array( 'spam' => array( 'action' => 'explode', 'target' => 5 ) ) );
        digg_assert_same( array( 'action' => 'flag', 'target' => 0 ), $p->actionFor( 'spam' ) );
        digg_assert_same( array( 'action' => 'flag', 'target' => 0 ), $p->actionFor( 'whatever' ) );
    }

    public static function testReasonIdentifiersAreStrict()
    {
        digg_assert_same( 'spam', DiggModerationPolicy::normaliseReason( ' Spam ' ) );
        digg_assert_same( '', DiggModerationPolicy::normaliseReason( 'off-topic' ) );
        digg_assert_same( '', DiggModerationPolicy::normaliseReason( array( 'spam' ) ) );
        digg_assert_same( '', DiggModerationPolicy::normaliseReason( "spam'; DROP" ) );
        digg_assert_same( false, self::policy()->isReason( 'other' ) );
    }

    public static function testBarsAreScaledToTheThreshold()
    {
        $p = self::policy();
        digg_assert_same( 50, $p->barPercent( 2, array( 'spam' => 2, 'offtopic' => 1 ) ) );
        digg_assert_same( 100, $p->barPercent( 8, array( 'spam' => 8 ) ) );
        digg_assert_same( 50, $p->barPercent( 4, array( 'spam' => 8, 'offtopic' => 4 ) ) );
        digg_assert_same( 0, $p->barPercent( 0, array() ) );
    }
}
