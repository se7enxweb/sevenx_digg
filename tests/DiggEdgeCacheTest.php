<?php
/**
 * DiggEdgeCache: which pages the CDN edge may keep, and the purge spool lines.
 */
class DiggEdgeCacheTest
{
    private static function config()
    {
        return array( 'max_age' => 60, 'swr' => 60, 'cdn_header' => 'Cloudflare-CDN-Cache-Control',
                      'never' => array( '/user', '/users/login', '/digg', '/content/edit' ) );
    }

    private static function anonymous( array $over = array() )
    {
        return $over + array( 'method' => 'GET', 'query' => '', 'path' => '/c/news/a-story', 'status' => 200,
                              'cookie' => '_ga=GA1.2.3', 'session' => false,
                              'headers' => array( 'Cache-Control: no-cache, must-revalidate', 'Content-Type: text/html' ) );
    }

    public static function testAnAnonymousPageIsKeptAMinuteAtTheEdgeOnly()
    {
        // only the CDN's header: the browser and Velocity keep no-cache, nothing but the purged edge holds the count
        digg_assert_same( array( 'Cloudflare-CDN-Cache-Control' => 'max-age=60, stale-while-revalidate=60' ),
                          DiggEdgeCache::decide( self::anonymous(), self::config() ) );
        digg_assert_same( 'max-age=60, stale-while-revalidate=60', current( DiggEdgeCache::decide( self::anonymous( array( 'method' => 'HEAD', 'path' => '/' ) ), self::config() ) ) );
    }

    public static function testAVoteOrAnyOtherPostIsNeverCached()
    {
        digg_assert_same( array(), DiggEdgeCache::decide( self::anonymous( array( 'method' => 'POST' ) ), self::config() ) );
        digg_assert_same( array(), DiggEdgeCache::decide( self::anonymous( array( 'method' => 'PUT' ) ), self::config() ) );
    }

    public static function testASessionOrSignInCookieIsNeverCached()
    {
        foreach ( array( 'eZSESSID=abc', 'eZSESSID4f2a=abc', 'x=1; is_logged_in=true', 'eZSessionCookie=1', 'remember_me=1',
                         'PHPSESSID=1', 'auth_token=1', 'access_token=1' ) as $cookie )
            digg_assert_same( array(), DiggEdgeCache::decide( self::anonymous( array( 'cookie' => $cookie ) ), self::config() ), $cookie );
        digg_assert_same( array(), DiggEdgeCache::decide( self::anonymous( array( 'session' => true ) ), self::config() ), 'session' );
    }

    public static function testAnAnswerThatSetsACookieOrIsPrivateIsNeverCached()
    {
        digg_assert_same( array(), DiggEdgeCache::decide( self::anonymous( array( 'headers' => array( 'Set-Cookie: eZSESSID=1' ) ) ), self::config() ) );
        digg_assert_same( array(), DiggEdgeCache::decide( self::anonymous( array( 'headers' => array( 'Cache-Control: private, no-store' ) ) ), self::config() ) );
        digg_assert_same( array(), DiggEdgeCache::decide( self::anonymous( array( 'headers' => array( 'cache-control: no-store' ) ) ), self::config() ) );
    }

    public static function testQueryStringsErrorsAndListedPathsAreNeverCached()
    {
        digg_assert_same( array(), DiggEdgeCache::decide( self::anonymous( array( 'query' => 'page=2' ) ), self::config() ) );
        digg_assert_same( array(), DiggEdgeCache::decide( self::anonymous( array( 'status' => 404 ) ), self::config() ) );
        digg_assert_same( array(), DiggEdgeCache::decide( self::anonymous( array( 'status' => 302 ) ), self::config() ) );
        foreach ( array( '/user/login', '/users/login', '/digg/vote/12', '/DIGG', '/content/edit/5' ) as $path )
            digg_assert_same( array(), DiggEdgeCache::decide( self::anonymous( array( 'path' => $path ) ), self::config() ), $path );
        // a prefix is a whole segment: /diggers is not /digg
        digg_assert_same( 'max-age=60, stale-while-revalidate=60', current( DiggEdgeCache::decide( self::anonymous( array( 'path' => '/diggers' ) ), self::config() ) ) );
    }

    public static function testNoMaxAgeOrABadHeaderNameSendsLess()
    {
        digg_assert_same( array(), DiggEdgeCache::decide( self::anonymous(), array( 'max_age' => 0 ) + self::config() ) );
        digg_assert_same( array( 'Cache-Control' => 'public, max-age=60' ),
                          DiggEdgeCache::decide( self::anonymous(), array( 'cdn_header' => "Bad\r\nX: 1" ) + self::config() ) );
        digg_assert_same( array( 'CDN-Cache-Control' => 'max-age=30' ),
                          DiggEdgeCache::decide( self::anonymous(), array( 'max_age' => 30, 'swr' => 0, 'cdn_header' => 'CDN-Cache-Control' ) + self::config() ) );
    }

    public static function testSpoolLinesAreNormalisedPathsWithoutTagsOrRepeats()
    {
        digg_assert_same( array( '/', '/c/news/a-story', '/c/news' ),
                          DiggEdgeCache::spoolLines( array( '', '/c/news/a-story', 'c/news/a-story', 'tag=c52', '/c/news?x=1', 'https://digg.example/c/news#top' ) ) );
        digg_assert_same( array( '/ok' ), DiggEdgeCache::spoolLines( array( "/bad\nline", '/a,b', '/ok', 42, '/sp ace' ) ) );
    }

    public static function testAStarOrTooManyPagesPurgeTheWholeSite()
    {
        digg_assert_same( array( '*' ), DiggEdgeCache::spoolLines( array( '/a', '*', '/b' ) ) );
        $many = array();
        for ( $i = 0; $i <= DiggEdgeCache::MAX_PATHS; $i++ )
            $many[] = '/p' . $i;
        digg_assert_same( array( '*' ), DiggEdgeCache::spoolLines( $many ) );
    }
}
