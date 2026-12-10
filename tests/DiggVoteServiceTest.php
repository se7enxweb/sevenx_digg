<?php
/**
 * DiggVoteService: the parts without a database.
 */
class DiggVoteServiceTest
{
    public static function testOptionFromTheRadioOfTheVoteAttribute()
    {
        digg_assert_same( DiggVoteService::OPTION_UNDIGG, DiggVoteService::optionFromInput( array( 'ContentObjectAttribute_data_option_value_7' => '1' ), 7 ) );
        digg_assert_same( DiggVoteService::OPTION_DIGG, DiggVoteService::optionFromInput( array( 'ContentObjectAttribute_data_option_value_7' => '0' ), 7 ) );
    }

    public static function testAnUnknownOptionValueIsADigg()
    {
        digg_assert_same( DiggVoteService::OPTION_DIGG, DiggVoteService::optionFromInput( array( 'ContentObjectAttribute_data_option_value_7' => '5' ), 7 ) );
        digg_assert_same( DiggVoteService::OPTION_DIGG, DiggVoteService::optionFromInput( array( 'ContentObjectAttribute_data_option_value_7' => array( '1' ) ), 7 ) );
    }

    public static function testOptionFromTheClickedButtonWithoutARadio()
    {
        digg_assert_same( DiggVoteService::OPTION_UNDIGG, DiggVoteService::optionFromInput( array( 'ActionCollectDiggInformation' => 'UnDigg it' ), 7 ) );
        digg_assert_same( DiggVoteService::OPTION_DIGG, DiggVoteService::optionFromInput( array( 'ActionCollectDiggInformation' => 'Digg it' ) ) );
        digg_assert_same( DiggVoteService::OPTION_DIGG, DiggVoteService::optionFromInput( array() ) );
    }

    public static function testTheRadioOfAnotherAttributeIsIgnored()
    {
        digg_assert_same( DiggVoteService::OPTION_DIGG, DiggVoteService::optionFromInput( array( 'ContentObjectAttribute_data_option_value_8' => '1' ), 7 ) );
    }

    public static function testPurgeHeaderNormalisesAndDeduplicatesPaths()
    {
        digg_assert_same( '/, /c/news/a-story, /c/news',
            DiggVoteService::purgeHeaderValue( array( '', '/c/news/a-story', 'c/news/a-story', '/c/news?x=1', 'https://digg.example/c/news#top' ) ) );
    }

    public static function testPurgeHeaderDropsValuesThatWouldBreakTheHeader()
    {
        digg_assert_same( '/ok', DiggVoteService::purgeHeaderValue( array( "/bad\r\nX-Injected: 1", '/a,b', '/ok', 42 ) ) );
        digg_assert_same( '', DiggVoteService::purgeHeaderValue( array() ) );
    }

    public static function testResultOfAVote()
    {
        $r = DiggVoteService::result( DiggVoteService::STATUS_OK, array( 'count' => '5', 'dugg' => 1 ), DiggVoteService::OPTION_DIGG );
        digg_assert_same( true, $r['ok'] );
        digg_assert_same( 'ok', $r['status'] );
        digg_assert_same( 5, $r['count'] );
        digg_assert_same( true, $r['dugg'] );
        digg_assert_same( true, $r['message'] !== '' );
    }

    public static function testResultOfAnUndiggSaysSo()
    {
        $r = DiggVoteService::result( DiggVoteService::STATUS_OK, array( 'count' => 4, 'dugg' => false ), DiggVoteService::OPTION_UNDIGG );
        digg_assert_same( false, $r['dugg'] );
        digg_assert_same( true, stripos( $r['message'], 'back' ) !== false );
    }

    public static function testResultOfARefusalIsNotOkAndHasNoState()
    {
        $r = DiggVoteService::result( DiggVoteService::STATUS_ANONYMOUS );
        digg_assert_same( false, $r['ok'] );
        digg_assert_same( 'anonymous_not_allowed', $r['status'] );
        digg_assert_same( null, $r['count'] );
        digg_assert_same( null, $r['dugg'] );
        digg_assert_same( true, $r['message'] !== '' );
    }

    public static function testSettingsFallBackToTheDefaultWithoutTheKernel()
    {
        digg_assert_same( 'enabled', DiggVoteService::setting( 'LiteSpeedPurge', 'enabled' ) );
    }

    public static function testPurgeEntriesAddTheSiteListingsAndTags()
    {
        digg_assert_same( array( '/c/news/a-story', '/', '/stories', '/all/upcoming', 'tag=digg-lists' ),
            DiggVoteService::purgeEntries( array( 'c/news/a-story', '' ), array( '/stories', 'all/upcoming', '/stories?x=1' ), array( 'digg-lists' ) ) );
    }

    public static function testPurgeTagsThatWouldBreakTheHeaderAreLeftOut()
    {
        digg_assert_same( array( '/', 'tag=ok.tag_1' ),
            DiggVoteService::purgeEntries( array( '' ), array(), array( 'ok.tag_1', 'bad tag', "x\r\ny", 'a,b', '', 42 ) ) );
    }
}
