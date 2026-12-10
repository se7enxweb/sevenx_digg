<?php
/**
 * ezjscServerFunctionsDigg: request handling with a fake service (no database).
 */
class DiggFakeVoteService
{
    public $calls = array();

    public function vote( $objectID, array $post )
    {
        $this->calls[] = array( 'vote', $objectID, $post );
        return DiggVoteService::result( DiggVoteService::STATUS_OK, array( 'count' => 3, 'dugg' => true ), DiggVoteService::OPTION_DIGG );
    }

    public function state( $objectID )
    {
        $this->calls[] = array( 'state', $objectID );
        return DiggVoteService::result( DiggVoteService::STATUS_OK, array( 'count' => 2, 'dugg' => false ) );
    }

    public function result( $status )
    {
        return DiggVoteService::result( $status );
    }
}

class EzjscServerFunctionsDiggTest
{
    public static function testAVoteIsTakenFromAPost()
    {
        $service = new DiggFakeVoteService();
        $r = ezjscServerFunctionsDigg::handleVote( 'POST', array( 'ContentObjectID' => '106024', 'x' => 'y' ), $service );
        digg_assert_same( true, $r['ok'] );
        digg_assert_same( 3, $r['count'] );
        digg_assert_same( array( 'vote', 106024, array( 'ContentObjectID' => '106024', 'x' => 'y' ) ), $service->calls[0] );
    }

    public static function testAGetNeverVotes()
    {
        $service = new DiggFakeVoteService();
        $r = ezjscServerFunctionsDigg::handleVote( 'GET', array( 'ContentObjectID' => '106024' ), $service );
        digg_assert_same( false, $r['ok'] );
        digg_assert_same( 'invalid', $r['status'] );
        digg_assert_same( array(), $service->calls );
    }

    public static function testABadObjectIdNeverVotes()
    {
        foreach ( array( array(), array( 'ContentObjectID' => '' ), array( 'ContentObjectID' => '0' ), array( 'ContentObjectID' => '12 OR 1=1' ),
                         array( 'ContentObjectID' => array( '1' ) ), array( 'ContentObjectID' => '-4' ) ) as $post )
        {
            $service = new DiggFakeVoteService();
            $r = ezjscServerFunctionsDigg::handleVote( 'post', $post, $service );
            digg_assert_same( 'not_found', $r['status'], json_encode( $post ) );
            digg_assert_same( array(), $service->calls );
        }
    }

    public static function testStateNeedsANumericObjectId()
    {
        $service = new DiggFakeVoteService();
        digg_assert_same( 'not_found', ezjscServerFunctionsDigg::handleState( 'abc', $service )['status'] );
        digg_assert_same( 'not_found', ezjscServerFunctionsDigg::handleState( null, $service )['status'] );
        $r = ezjscServerFunctionsDigg::handleState( '42', $service );
        digg_assert_same( 2, $r['count'] );
        digg_assert_same( array( 'state', 42 ), $service->calls[0] );
    }

    public static function testAnswersAreNeverCached()
    {
        digg_assert_same( -1, ezjscServerFunctionsDigg::getCacheTime( 'vote' ) );
    }
}
