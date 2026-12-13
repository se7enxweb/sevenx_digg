<?php
/**
 * A short shared cache of anonymous pages at a CDN edge (Cloudflare), and the purge queue that keeps it current.
 *
 * Off unless sevenx_digg.ini [EdgeCacheSettings] Enabled=enabled. Then:
 * - preOutput() (response/preoutput) adds the CDN's own header (CDNHeader, e.g. Cloudflare-CDN-Cache-Control:
 *   max-age=<MaxAge>, stale-while-revalidate=<StaleWhileRevalidate>) and leaves Cache-Control as the kernel sent it, so
 *   only the edge, which a vote purges, keeps the page (without a CDNHeader: "Cache-Control: public, max-age=<MaxAge>"),
 *   only for a visitor without any session or sign-in cookie, a GET or HEAD without a query string, a 200 answer that
 *   sets no cookie and that nothing else marked private or no-store, outside the paths of NeverCachePaths[]. Every
 *   other page keeps the kernel's headers. Votes are never touched: they are POSTs, and a voter's page (it shows their
 *   vote) carries their session cookie.
 * - queuePurge() appends the pages that changed (after a vote, a moderation action, a publish or a comment) to a spool
 *   file (PurgeSpoolFile); "xsh network:cloudflare:purge:watch" on the serving node reads it, drops repeats and purges
 *   those pages at the CDN in one request. "*" in the spool purges every page of the site.
 * - contentCache() / contentCacheAll() (content/cache, content/cache/all) queue the pages a publish changed.
 *
 * The pure part (decide(), spoolLines()) needs no kernel and is unit tested.
 *
 * @copyright Copyright (C) 1998 - 2026 7x and the Exponential Foundation. All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 */
class DiggEdgeCache
{
    /** more changed pages than this in one change purge the whole site ("*") */
    const MAX_PATHS = 200;

    /**
     * The headers that make the page cacheable at the edge, or an empty array to leave it as it is.
     *
     * @param array $request method, query (string), path (string), status (int), cookie (string), session (bool:
     *                       the current user is signed in or a session exists), headers (string[] already set)
     * @param array $config  max_age (int), swr (int), cdn_header (string, empty for none), never (string[] path prefixes)
     * @return array name => value
     */
    public static function decide( array $request, array $config )
    {
        $method = strtoupper( (string)( isset( $request['method'] ) ? $request['method'] : '' ) );
        if ( $method !== 'GET' && $method !== 'HEAD' )
            return array();
        if ( (string)( isset( $request['query'] ) ? $request['query'] : '' ) !== '' )
            return array();
        if ( (int)( isset( $request['status'] ) ? $request['status'] : 0 ) !== 200 )
            return array();
        if ( !empty( $request['session'] ) )
            return array();
        // any session or sign-in cookie: the page may be this visitor's own (their vote, their name)
        $cookie = (string)( isset( $request['cookie'] ) ? $request['cookie'] : '' );
        if ( preg_match( '/(^|;)\s*(eZSESSID[0-9a-f]*|eZSessionCookie|is_logged_in|remember_[^=]*|auth_token|access_token|PHPSESSID)=/i', $cookie ) )
            return array();
        foreach ( (array)( isset( $request['headers'] ) ? $request['headers'] : array() ) as $line )
        {
            $line = (string)$line;
            if ( stripos( $line, 'set-cookie:' ) === 0 )
                return array();
            if ( stripos( $line, 'cache-control:' ) === 0 && preg_match( '/\b(private|no-store)\b/i', $line ) )
                return array();
        }
        $path = '/' . ltrim( (string)( isset( $request['path'] ) ? $request['path'] : '' ), '/' );
        foreach ( (array)( isset( $config['never'] ) ? $config['never'] : array() ) as $prefix )
        {
            $prefix = '/' . trim( (string)$prefix, '/' );
            if ( $prefix !== '/' && ( strcasecmp( $path, $prefix ) === 0 || stripos( $path, $prefix . '/' ) === 0 ) )
                return array();
        }
        $maxAge = max( 0, (int)( isset( $config['max_age'] ) ? $config['max_age'] : 0 ) );
        if ( $maxAge === 0 )
            return array();
        // With the CDN's own header only the edge keeps the page: the browser, the application server's response
        // cache (Velocity) and any proxy keep the kernel's Cache-Control (no-cache), and none of them is purged by a
        // vote: a public max-age there showed the voter and every visitor the count before the vote for a minute.
        $cdn = (string)( isset( $config['cdn_header'] ) ? $config['cdn_header'] : '' );
        if ( $cdn !== '' && preg_match( '/^[A-Za-z0-9-]+$/', $cdn ) )
        {
            $swr = max( 0, (int)( isset( $config['swr'] ) ? $config['swr'] : 0 ) );
            return array( $cdn => 'max-age=' . $maxAge . ( $swr ? ', stale-while-revalidate=' . $swr : '' ) );
        }
        return array( 'Cache-Control' => 'public, max-age=' . $maxAge );
    }

    /**
     * The spool lines for the changed pages: normalised paths ("/" for the front page), no tags, no query strings,
     * no repeats; "*" alone when there are more than MAX_PATHS or "*" was asked for.
     *
     * @param array $paths
     * @return string[]
     */
    public static function spoolLines( array $paths )
    {
        $lines = array();
        foreach ( $paths as $path )
        {
            if ( !is_string( $path ) )
                continue;
            $path = trim( $path );
            if ( $path === '*' )
                return array( '*' );
            if ( strpos( $path, 'tag=' ) === 0 )
                continue;
            $path = preg_replace( '#^[a-z][a-z0-9+.-]*://[^/]*#i', '', $path );
            $path = preg_replace( '/[?#].*$/s', '', $path );
            if ( preg_match( '/[\x00-\x20\x7f,]/', $path ) )
                continue;
            $path = '/' . ltrim( $path, '/' );
            $lines[$path] = true;
        }
        if ( count( $lines ) > self::MAX_PATHS )
            return array( '*' );
        return array_keys( $lines );
    }

    /**
     * response/preoutput: the edge headers for an anonymous page (see the class). Never changes the page.
     *
     * @param string|null $html
     * @return string|null
     */
    public static function preOutput( $html )
    {
        try
        {
            // no PHP_SAPI test: Exponential Velocity runs pages under the CLI SAPI with its own header functions
            if ( !self::enabled() || headers_sent() )
                return $html;
            $user = eZUser::currentUser();
            $session = ( $user && $user->isRegistered() ) || ( class_exists( 'eZSession' ) && eZSession::hasStarted() );
            $headers = self::decide( array(
                'method' => isset( $_SERVER['REQUEST_METHOD'] ) ? $_SERVER['REQUEST_METHOD'] : '',
                'query' => isset( $_SERVER['QUERY_STRING'] ) ? $_SERVER['QUERY_STRING'] : '',
                'path' => parse_url( isset( $_SERVER['REQUEST_URI'] ) ? $_SERVER['REQUEST_URI'] : '/', PHP_URL_PATH ),
                'status' => http_response_code() ?: 200,
                'cookie' => isset( $_SERVER['HTTP_COOKIE'] ) ? $_SERVER['HTTP_COOKIE'] : '',
                'session' => $session,
                'headers' => headers_list(),
            ), self::config() );
            if ( $headers )
            {
                if ( isset( $headers['Cache-Control'] ) )
                {
                    header_remove( 'Pragma' );
                    header_remove( 'Expires' );
                }
                foreach ( $headers as $name => $value )
                    header( $name . ': ' . $value );
            }
        }
        catch ( Throwable $e )
        {
            eZDebug::writeError( $e->getMessage(), __METHOD__ );
        }
        return $html;
    }

    /**
     * content/cache: a publish (a story, a comment) or another change cleared these nodes' views.
     *
     * @param int[] $nodeList
     * @param int[] $objectList
     */
    public static function contentCache( $nodeList = array(), $objectList = array() )
    {
        try
        {
            if ( !self::enabled() )
                return;
            $nodeList = array_values( array_unique( array_map( 'intval', (array)$nodeList ) ) );
            if ( count( $nodeList ) > self::MAX_PATHS )
            {
                self::queuePurge( array( '*' ) );
                return;
            }
            $paths = array( '/' );
            foreach ( $nodeList as $nodeID )
            {
                $node = $nodeID ? eZContentObjectTreeNode::fetch( $nodeID ) : null;
                if ( !$node )
                    continue;
                $url = (string)$node->attribute( 'url_alias' );
                eZURI::transformURI( $url, false, 'relative' );
                $paths[] = $url;
            }
            self::queuePurge( array_merge( $paths, (array)DiggVoteService::setting( 'LiteSpeedPurgePaths', array() ) ) );
        }
        catch ( Throwable $e )
        {
            eZDebug::writeError( $e->getMessage(), __METHOD__ );
        }
    }

    /**
     * content/cache/all: every view cache was cleared, so every page of the site goes at the edge too.
     */
    public static function contentCacheAll()
    {
        if ( self::enabled() )
            self::queuePurge( array( '*' ) );
    }

    /**
     * Appends the changed pages to the purge spool (one path a line, under an exclusive lock).
     *
     * @param string[] $paths
     * @return string[] the lines written
     */
    public static function queuePurge( array $paths )
    {
        if ( !self::enabled() )
            return array();
        $lines = self::spoolLines( $paths );
        $file = self::spoolFile();
        if ( !$lines || $file === '' )
            return array();
        $dir = dirname( $file );
        if ( !is_dir( $dir ) )
            @mkdir( $dir, 0775, true );
        $fp = @fopen( $file, 'ab' );
        if ( !$fp )
        {
            eZDebug::writeWarning( "Cannot write the edge purge spool $file", __METHOD__ );
            return array();
        }
        if ( flock( $fp, LOCK_EX ) )
        {
            fwrite( $fp, implode( "\n", $lines ) . "\n" );
            fflush( $fp );
            flock( $fp, LOCK_UN );
        }
        fclose( $fp );
        return $lines;
    }

    /** @return bool */
    public static function enabled()
    {
        return self::setting( 'Enabled', 'disabled' ) === 'enabled';
    }

    /** @return string the spool file, absolute (a relative setting is below the installation) */
    public static function spoolFile()
    {
        $file = trim( (string)self::setting( 'PurgeSpoolFile', '' ) );
        if ( $file === '' )
            return '';
        return $file[0] === '/' ? $file : rtrim( getcwd(), '/' ) . '/' . $file;
    }

    /** @return array the decide() configuration from the settings */
    public static function config()
    {
        return array(
            'max_age' => (int)self::setting( 'MaxAge', 60 ),
            'swr' => (int)self::setting( 'StaleWhileRevalidate', 60 ),
            'cdn_header' => (string)self::setting( 'CDNHeader', 'Cloudflare-CDN-Cache-Control' ),
            'never' => (array)self::setting( 'NeverCachePaths', array() ),
        );
    }

    /**
     * @param string $name
     * @param mixed $default
     * @return mixed
     */
    public static function setting( $name, $default = null )
    {
        $ini = eZINI::instance( 'sevenx_digg.ini' );
        return $ini->hasVariable( 'EdgeCacheSettings', $name ) ? $ini->variable( 'EdgeCacheSettings', $name ) : $default;
    }
}
