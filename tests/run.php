<?php
/**
 * sevenx_digg tests that need no kernel and no database: php tests/run.php
 * The shared vote service's pure parts (option, LiteSpeed purge header, result) and the ezjscore function's request
 * handling (POST only, object id checks) with a fake service; story moderation's rules (threshold, majority reason,
 * actions) and its signed action links (signature, expiry, single use); the CDN edge cache's rules and purge spool. Exit 0 when every test passes.
 *
 * @copyright Copyright (C) 1998 - 2026 7x and the Exponential Foundation. All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 */
if ( !class_exists( 'ezjscServerFunctions' ) )
{
    // the base class of ezjscore, as far as these tests need it
    abstract class ezjscServerFunctions
    {
    }
}
$root = dirname( __DIR__ );
require $root . '/classes/diggvoteservice.php';
require $root . '/classes/ezjscserverfunctionsdigg.php';
require $root . '/classes/diggmoderationpolicy.php';
require $root . '/classes/diggmoderationtoken.php';
require $root . '/classes/diggedgecache.php';
require __DIR__ . '/DiggVoteServiceTest.php';
require __DIR__ . '/EzjscServerFunctionsDiggTest.php';
require __DIR__ . '/DiggModerationPolicyTest.php';
require __DIR__ . '/DiggModerationTokenTest.php';
require __DIR__ . '/DiggEdgeCacheTest.php';

$failures = 0;
$count = 0;
foreach ( array( 'DiggVoteServiceTest', 'EzjscServerFunctionsDiggTest', 'DiggModerationPolicyTest', 'DiggModerationTokenTest', 'DiggEdgeCacheTest' ) as $class )
{
    foreach ( get_class_methods( $class ) as $method )
    {
        if ( strpos( $method, 'test' ) !== 0 )
            continue;
        $count++;
        try
        {
            $class::$method();
            echo "PASS $class::$method\n";
        }
        catch ( Throwable $e )
        {
            $failures++;
            echo "FAIL $class::$method: " . $e->getMessage() . "\n";
        }
    }
}
echo ( $failures ? 'FAIL' : 'PASS' ) . ": $count tests, $failures failed\n";
exit( $failures ? 1 : 0 );

/**
 * @param mixed $expected
 * @param mixed $actual
 */
function digg_assert_same( $expected, $actual, $what = '' )
{
    if ( $expected !== $actual )
        throw new RuntimeException( ( $what ? "$what: " : '' ) . 'expected ' . var_export( $expected, true ) . ', got ' . var_export( $actual, true ) );
}
