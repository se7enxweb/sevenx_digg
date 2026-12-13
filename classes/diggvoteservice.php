<?php
/**
 * File containing the DiggVoteService class.
 *
 * @copyright Copyright (C) 1998 - 2026 7x and the Exponential Foundation. All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 * @package sevenx_digg
 */

/**
 * The one place a digg vote is checked, stored and made visible.
 *
 * Both ways of voting use it: the form post to contextual/action (modules/contextual/collectdigginformation.php,
 * the path that works without JavaScript) and the AJAX call digg::vote of ezjscore (ezjscServerFunctionsDigg).
 * A vote is an information collection of the story's vote attribute (ezdiggboxoption): option 0 is a digg,
 * option 1 an undigg, read from the same form fields in both cases.
 *
 * The pure helpers (option, purge header, result) need no database, so they are unit tested on their own.
 */
class DiggVoteService
{
    const OPTION_DIGG = 0;
    const OPTION_UNDIGG = 1;

    const STATUS_OK = 'ok';
    const STATUS_NOT_FOUND = 'not_found';
    const STATUS_NO_READ = 'no_read';
    const STATUS_NOT_COLLECTOR = 'not_collector';
    const STATUS_ANONYMOUS = 'anonymous_not_allowed';
    const STATUS_EXISTING = 'existing_data';
    const STATUS_INVALID = 'invalid';

    /**
     * Checks whether the current user may vote on the object, as the form post always did.
     *
     * @param eZContentObject|null $object
     * @return array status (one of the STATUS_ constants), user, is_logged_in, allow_anonymous, handling,
     *               collection (the user's existing vote, false when none)
     */
    public static function check( $object )
    {
        $result = array( 'status' => self::STATUS_OK, 'user' => null, 'is_logged_in' => false,
                         'allow_anonymous' => true, 'handling' => false, 'collection' => false );
        if ( !$object instanceof eZContentObject )
        {
            $result['status'] = self::STATUS_NOT_FOUND;
            return $result;
        }
        if ( !$object->attribute( 'can_read' ) )
        {
            $result['status'] = self::STATUS_NO_READ;
            return $result;
        }
        if ( !self::voteAttribute( $object ) )
        {
            $result['status'] = self::STATUS_NOT_COLLECTOR;
            return $result;
        }
        $user = eZUser::currentUser();
        $result['user'] = $user;
        $result['is_logged_in'] = (bool)$user->attribute( 'is_logged_in' );
        if ( !$result['is_logged_in'] )
        {
            $result['allow_anonymous'] = (bool)DiggInfoCollection::allowAnonymous( $object );
            // an anonymous voter is told apart by the session: make sure there is one
            if ( session_id() === '' && class_exists( 'eZSession' ) )
                eZSession::start();
        }
        $result['handling'] = DiggInfoCollection::userDataHandling( $object );
        if ( $result['handling'] == 'unique' || $result['handling'] == 'overwrite' )
            $result['collection'] = DiggInfoCollection::fetchByUserIdentifier( DiggInfoCollection::currentUserIdentifier(), $object->attribute( 'id' ) );
        if ( !$result['is_logged_in'] && !$result['allow_anonymous'] )
            $result['status'] = self::STATUS_ANONYMOUS;
        else if ( $result['handling'] == 'unique' && $result['collection'] )
            $result['status'] = self::STATUS_EXISTING;
        return $result;
    }

    /**
     * Validates the posted vote fields and stores the vote (a new collection, or the user's existing one updated).
     * A vote that does not validate is not kept.
     *
     * @param eZContentObject $object
     * @param DiggInfoCollection|false $collection the user's existing vote from check()
     * @param eZHTTPTool $http
     * @return array stored (bool), collection, unvalidated_attributes, collection_attributes, require_fixup
     */
    public static function store( eZContentObject $object, $collection, eZHTTPTool $http )
    {
        $newCollection = false;
        if ( !$collection )
        {
            $collection = DiggInfoCollection::create( $object->attribute( 'id' ), DiggInfoCollection::currentUserIdentifier() );
            $collection->store();
            $newCollection = true;
        }
        else
            $collection->setAttribute( 'modified', time() );

        $contentObjectAttributes = $object->currentVersion()->contentObjectAttributes();
        $attributeDataBaseName = 'ContentObjectAttribute';
        $unvalidatedAttributes = array();
        $canCollect = true;
        $requireFixup = false;
        foreach ( $contentObjectAttributes as $contentObjectAttribute )
        {
            $contentClassAttribute = $contentObjectAttribute->contentClassAttribute();
            if ( !$contentClassAttribute->attribute( 'is_information_collector' ) )
                continue;
            $inputParameters = null;
            $status = $contentObjectAttribute->validateInformation( $http, $attributeDataBaseName, $inputParameters );
            if ( $status == eZInputValidator::STATE_INTERMEDIATE )
                $requireFixup = true;
            else if ( $status == eZInputValidator::STATE_INVALID )
            {
                $canCollect = false;
                $description = $contentObjectAttribute->attribute( 'validation_error' );
                if ( !$contentObjectAttribute->attribute( 'has_validation_error' ) )
                    $description = 'Attribute did not validate as it seems to missing in form.';
                else if ( !$description )
                    $description = false;
                $unvalidatedAttributes[] = array( 'id' => $contentObjectAttribute->attribute( 'id' ),
                                                  'identifier' => $contentClassAttribute->attribute( 'identifier' ),
                                                  'name' => $contentClassAttribute->attribute( 'name' ),
                                                  'description' => $description );
            }
        }

        $collectionAttributes = array();
        $db = eZDB::instance();
        $db->begin();
        foreach ( $contentObjectAttributes as $contentObjectAttribute )
        {
            $contentClassAttribute = $contentObjectAttribute->contentClassAttribute();
            if ( !$contentClassAttribute->attribute( 'is_information_collector' ) )
                continue;
            if ( $newCollection )
                $collectionAttribute = DiggInfoCollectionAttribute::create( $collection->attribute( 'id' ) );
            else
                $collectionAttribute = DiggInfoCollectionAttribute::fetchByObjectAttributeID( $collection->attribute( 'id' ), $contentObjectAttribute->attribute( 'id' ) );
            if ( $collectionAttribute
                 && $contentObjectAttribute->collectInformation( $collection, $collectionAttribute, $http, $attributeDataBaseName )
                 && $canCollect )
                $collectionAttribute->store();
            $collectionAttributes[$contentObjectAttribute->attribute( 'id' )] = $collectionAttribute;
        }
        $db->commit();

        if ( $canCollect )
            $collection->sync();
        else
            $collection->remove();

        return array( 'stored' => $canCollect, 'collection' => $collection, 'unvalidated_attributes' => $unvalidatedAttributes,
                      'collection_attributes' => $collectionAttributes, 'require_fixup' => $requireFixup );
    }

    /**
     * Makes a stored vote visible everywhere: the count and the voter's state are part of the story's cached views,
     * of its lists' cache-blocks and of the member pages, and anonymous copies may be kept by a LiteSpeed page cache.
     *
     * @param eZContentObject $object
     * @param eZUser $user the voter
     * @param bool $sendPurgeHeader send X-LiteSpeed-Purge for the pages that show the vote ([VoteSettings] LiteSpeedPurge)
     * @return string[] the purged paths and tags (empty when no header was sent)
     */
    public static function afterVote( eZContentObject $object, $user, $sendPurgeHeader = null )
    {
        $objectID = (int)$object->attribute( 'id' );
        // The views of the story, its parents and the listing pages of viewcache.ini; and the vote version the lists'
        // cache-blocks are keyed on (expiring the whole template-block cache cost a list 10 s).
        eZContentCacheManager::clearObjectViewCacheIfNeeded( $objectID );
        $expiry = eZExpiryHandler::instance();
        $expiry->setTimestamp( 'digg-vote-version', max( time(), (int)$expiry->getTimestamp( 'digg-vote-version', 0 ) + 1 ) );
        // Written now, not at shutdown: the browser asks for the next page at once.
        $expiry->store();
        // expiry.php is read with include(): drop OPcache's copy too, or the next requests keep the old version
        // for up to opcache.revalidate_freq seconds.
        if ( function_exists( 'opcache_invalidate' ) )
            opcache_invalidate( eZExpiryHandler::filePath(), true );

        // The member pages show the count and the vote link as well: the submitter's and the voter's profile and its
        // lists ("submitted", "diggs": the member node's children), and those of every member who voted on the story.
        $memberIDs = array( (int)$object->attribute( 'owner_id' ), $user ? (int)$user->attribute( 'contentobject_id' ) : 0 );
        foreach ( eZDB::instance()->arrayQuery( 'SELECT DISTINCT creator_id FROM digginfocollection WHERE contentobject_id = ' . $objectID ) as $voterRow )
            $memberIDs[] = (int)$voterRow['creator_id'];
        $memberNodes = array();
        $paths = array();
        foreach ( array_unique( $memberIDs ) as $memberID )
        {
            $member = $memberID ? eZContentObject::fetch( $memberID ) : null;
            $memberNode = $member ? $member->attribute( 'main_node' ) : null;
            if ( !$memberNode )
                continue;
            $memberNodes[] = (int)$memberNode->attribute( 'node_id' );
            $paths[] = $memberNode->attribute( 'url_alias' );
            foreach ( $memberNode->children() as $child )
            {
                $memberNodes[] = (int)$child->attribute( 'node_id' );
                $paths[] = $child->attribute( 'url_alias' );
            }
        }
        if ( $memberNodes )
            eZContentCacheManager::clearNodeViewCacheArray( $memberNodes );

        if ( $sendPurgeHeader === null )
            $sendPurgeHeader = self::setting( 'LiteSpeedPurge', 'enabled' ) === 'enabled';
        // the CDN edge keeps anonymous copies too ([EdgeCacheSettings], DiggEdgeCache): its purge needs the same pages
        $edge = class_exists( 'DiggEdgeCache' ) && DiggEdgeCache::enabled();
        if ( !$sendPurgeHeader && !$edge )
            return array();
        // the story at each of its locations, every parent up to the top, the front page and the votes page
        foreach ( $object->attribute( 'assigned_nodes' ) as $node )
        {
            $paths[] = $node->attribute( 'url_alias' );
            $paths[] = 'contextual/diggcollectedinfo/' . (int)$node->attribute( 'node_id' );
            foreach ( $node->attribute( 'path' ) as $parent )
                if ( (int)$parent->attribute( 'depth' ) > 1 )
                    $paths[] = $parent->attribute( 'url_alias' );
        }
        $paths[] = '';
        $list = array();
        foreach ( $paths as $path )
        {
            $url = (string)$path;
            eZURI::transformURI( $url, false, 'relative' );
            $list[] = $url;
        }
        if ( !$sendPurgeHeader )
        {
            DiggEdgeCache::queuePurge( self::purgeEntries( $list, (array)self::setting( 'LiteSpeedPurgePaths', array() ) ) );
            return array();
        }
        return self::sendPurgeHeader( $list );
    }

    /**
     * Sends X-LiteSpeed-Purge for the given pages plus the site's listing pages ([VoteSettings] LiteSpeedPurgePaths[])
     * and tags ([VoteSettings] LiteSpeedPurgeTags[]). Used after a vote and after a moderation action.
     *
     * @param string[] $urls relative URLs of the pages that changed
     * @return string[] the purged paths and tags (tag=<name>)
     */
    public static function sendPurgeHeader( array $urls )
    {
        $entries = self::purgeEntries( $urls, (array)self::setting( 'LiteSpeedPurgePaths', array() ),
                                       (array)self::setting( 'LiteSpeedPurgeTags', array() ) );
        if ( $entries && !headers_sent() && PHP_SAPI !== 'cli' )
            header( 'X-LiteSpeed-Purge: ' . implode( ', ', $entries ), false );
        // the same pages at the CDN edge (DiggEdgeCache; nothing while [EdgeCacheSettings] Enabled=disabled)
        if ( $entries && class_exists( 'DiggEdgeCache' ) )
            DiggEdgeCache::queuePurge( $entries );
        return $entries;
    }

    /**
     * The entries of an X-LiteSpeed-Purge header: the normalised paths of the changed pages and of the site's listing
     * pages, then "tag=<name>" for each tag. LiteSpeed purges a URL exactly, without its query string or what is below
     * it, so pages with offsets (/all/upcoming/(offset)/20) are best reached by a tag their responses carry
     * (X-LiteSpeed-Tag). Tags keep letters, digits, "_", "-" and "."; anything else is left out.
     *
     * @param string[] $urls
     * @param string[] $extraPaths
     * @param string[] $tags
     * @return string[]
     */
    public static function purgeEntries( array $urls, array $extraPaths = array(), array $tags = array() )
    {
        $entries = self::purgePaths( array_merge( $urls, $extraPaths ) );
        foreach ( $tags as $tag )
        {
            if ( is_string( $tag ) && preg_match( '/^[A-Za-z0-9_.-]{1,64}$/', trim( $tag ) ) )
                $entries[] = 'tag=' . trim( $tag );
        }
        return array_values( array_unique( $entries ) );
    }

    /**
     * The vote count (diggs) of the object and whether the current reader's vote is a digg.
     * A member is looked up by user id; an anonymous visitor by the session the vote module tells voters apart by.
     *
     * @param eZContentObject $object
     * @return array count (int), dugg (bool)
     */
    public static function state( eZContentObject $object )
    {
        $attribute = self::voteAttribute( $object );
        $count = 0;
        if ( $attribute )
        {
            $counts = DiggInfoCollection::fetchCountList( $attribute->attribute( 'id' ) );
            $count = isset( $counts[self::OPTION_DIGG] ) ? (int)$counts[self::OPTION_DIGG] : 0;
        }
        $user = eZUser::currentUser();
        $dugg = false;
        if ( $user->attribute( 'is_logged_in' ) )
        {
            $info = new DiggInfoCollection();
            $dugg = (bool)$info->fetchCollectionDuggForObjectByUserID( $object->attribute( 'id' ), $user->attribute( 'contentobject_id' ) );
        }
        else if ( session_id() !== '' )
        {
            $collection = DiggInfoCollection::fetchByUserIdentifier( DiggInfoCollection::currentUserIdentifier(), $object->attribute( 'id' ) );
            if ( $collection && $attribute )
            {
                $row = DiggInfoCollectionAttribute::fetchByObjectAttributeID( $collection->attribute( 'id' ), $attribute->attribute( 'id' ) );
                $dugg = $row && (int)$row->attribute( 'data_int' ) === self::OPTION_DIGG;
            }
        }
        return array( 'count' => $count, 'dugg' => $dugg );
    }

    /**
     * The first information collecting attribute of the object that is a vote (ezdiggboxoption), else the first
     * information collector, else null.
     *
     * @param eZContentObject $object
     * @return eZContentObjectAttribute|null
     */
    public static function voteAttribute( eZContentObject $object )
    {
        $first = null;
        foreach ( $object->currentVersion()->contentObjectAttributes() as $attribute )
        {
            if ( !$attribute->contentClassAttributeIsInformationCollector() )
                continue;
            if ( $attribute->attribute( 'data_type_string' ) === 'ezdiggboxoption' )
                return $attribute;
            if ( $first === null )
                $first = $attribute;
        }
        return $first;
    }

    /**
     * The option a vote request asks for, from its posted fields: the option radio of the vote attribute, else the
     * clicked button ("UnDigg it" is an undigg), else a digg.
     *
     * @param array $post the posted fields
     * @param int|null $attributeID the vote attribute's id
     * @return int OPTION_DIGG or OPTION_UNDIGG
     */
    public static function optionFromInput( array $post, $attributeID = null )
    {
        if ( $attributeID !== null )
        {
            $name = 'ContentObjectAttribute_data_option_value_' . (int)$attributeID;
            if ( isset( $post[$name] ) && is_scalar( $post[$name] ) )
                return (int)$post[$name] === self::OPTION_UNDIGG ? self::OPTION_UNDIGG : self::OPTION_DIGG;
        }
        if ( isset( $post['ActionCollectDiggInformation'] ) && is_string( $post['ActionCollectDiggInformation'] )
             && stripos( $post['ActionCollectDiggInformation'], 'undigg' ) !== false )
            return self::OPTION_UNDIGG;
        return self::OPTION_DIGG;
    }

    /**
     * The value of an X-LiteSpeed-Purge header for the given relative URLs: each starts with one slash, no query
     * string, no duplicates, comma separated.
     *
     * @param string[] $urls
     * @return string empty when there is nothing to purge
     */
    public static function purgeHeaderValue( array $urls )
    {
        return implode( ', ', self::purgePaths( $urls ) );
    }

    /**
     * @param string[] $urls
     * @return string[] the normalised paths of purgeHeaderValue()
     */
    public static function purgePaths( array $urls )
    {
        $paths = array();
        foreach ( $urls as $url )
        {
            if ( !is_string( $url ) )
                continue;
            $url = preg_replace( '/[?#].*$/', '', trim( $url ) );
            // a full URL keeps only its path
            if ( preg_match( '#^[a-z][a-z0-9+.-]*://[^/]*(/.*)?$#i', $url, $m ) )
                $url = isset( $m[1] ) ? $m[1] : '';
            // a header value never carries a line break or a comma of its own
            if ( preg_match( '/[\r\n,]/', $url ) )
                continue;
            $url = '/' . ltrim( $url, '/' );
            $paths[$url] = true;
        }
        return array_keys( $paths );
    }

    /**
     * The answer of a vote or state request, as the JavaScript reads it.
     *
     * @param string $status one of the STATUS_ constants
     * @param array|null $state count and dugg from state()
     * @param int|null $option the option that was voted
     * @return array ok, status, dugg, count, message
     */
    public static function result( $status, $state = null, $option = null )
    {
        $messages = array(
            self::STATUS_OK => $option === self::OPTION_UNDIGG ? 'Your digg was taken back.' : ( $option === null ? '' : 'Dugg! Thanks for your vote.' ),
            self::STATUS_NOT_FOUND => 'This story is not available.',
            self::STATUS_NO_READ => 'You may not read this story.',
            self::STATUS_NOT_COLLECTOR => 'This story takes no votes.',
            self::STATUS_ANONYMOUS => 'Please sign in to digg stories.',
            self::STATUS_EXISTING => 'You have already dugg this story.',
            self::STATUS_INVALID => 'The vote could not be stored.',
        );
        $message = isset( $messages[$status] ) ? $messages[$status] : 'The vote could not be stored.';
        if ( class_exists( 'ezpI18n' ) && $message !== '' )
            $message = ezpI18n::tr( 'extension/sevenx_digg/vote', $message );
        return array( 'ok' => $status === self::STATUS_OK,
                      'status' => (string)$status,
                      'dugg' => $state ? (bool)$state['dugg'] : null,
                      'count' => $state ? (int)$state['count'] : null,
                      'message' => $message );
    }

    /**
     * A [VoteSettings] value of sevenx_digg.ini.
     */
    public static function setting( $name, $default = null )
    {
        if ( !class_exists( 'eZINI' ) )
            return $default;
        $ini = eZINI::instance( 'sevenx_digg.ini' );
        return $ini->hasVariable( 'VoteSettings', $name ) ? $ini->variable( 'VoteSettings', $name ) : $default;
    }
}
