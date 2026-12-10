<?php
/**
 * File containing the DiggModerationPolicy class.
 *
 * @copyright Copyright (C) 1998 - 2026 7x and the Exponential Foundation. All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 * @package sevenx_digg
 */

/**
 * The decisions of story moderation, without kernel or database: which reports count, whether they reach the
 * threshold, which reason wins and what that reason does. DiggModerationService feeds it the stored reports and the
 * settings of diggmoderation.ini, so the rules are tested on their own (tests/DiggModerationPolicyTest.php).
 */
class DiggModerationPolicy
{
    const ACTION_MOVE = 'move';
    const ACTION_HIDE = 'hide';
    const ACTION_DEMOTE = 'demote';
    const ACTION_FLAG = 'flag';

    /** @var int */
    protected $threshold;
    /** @var string[] the reasons in their order of precedence */
    protected $reasons;
    /** @var array reason => array( 'action' => string, 'target' => int ) */
    protected $actions;

    /**
     * @param int $threshold reports from this many different members trigger an action (at least 1)
     * @param string[] $reasons the reason identifiers, in their order of precedence
     * @param array $actions reason => array( 'action' => move|hide|demote|flag, 'target' => node id or 0 )
     */
    public function __construct( $threshold, array $reasons, array $actions = array() )
    {
        $this->threshold = max( 1, (int)$threshold );
        $this->reasons = array();
        foreach ( $reasons as $reason )
        {
            $reason = self::normaliseReason( $reason );
            if ( $reason !== '' && !in_array( $reason, $this->reasons, true ) )
                $this->reasons[] = $reason;
        }
        $this->actions = $actions;
    }

    /**
     * The policy of the site's diggmoderation.ini.
     *
     * @return DiggModerationPolicy
     */
    public static function fromINI()
    {
        $ini = eZINI::instance( 'diggmoderation.ini' );
        $reasons = $ini->variable( 'ModerationSettings', 'ReasonList' );
        $actions = array();
        foreach ( $reasons as $reason )
        {
            $group = 'Reason_' . $reason;
            if ( !$ini->hasGroup( $group ) )
                continue;
            $actions[$reason] = array(
                'action' => $ini->hasVariable( $group, 'Action' ) ? $ini->variable( $group, 'Action' ) : self::ACTION_FLAG,
                'target' => $ini->hasVariable( $group, 'MoveTargetNodeID' ) ? (int)$ini->variable( $group, 'MoveTargetNodeID' ) : 0 );
        }
        return new self( (int)$ini->variable( 'ModerationSettings', 'Threshold' ), $reasons, $actions );
    }

    /**
     * @param mixed $reason
     * @return string a reason identifier: lower case letters, digits and underscores; '' for anything else
     */
    public static function normaliseReason( $reason )
    {
        if ( !is_string( $reason ) )
            return '';
        $reason = strtolower( trim( $reason ) );
        return preg_match( '/^[a-z0-9_]{1,32}$/', $reason ) ? $reason : '';
    }

    /**
     * @return int
     */
    public function threshold()
    {
        return $this->threshold;
    }

    /**
     * @return string[]
     */
    public function reasons()
    {
        return $this->reasons;
    }

    /**
     * @param mixed $reason
     * @return bool whether a member may give this reason
     */
    public function isReason( $reason )
    {
        $reason = self::normaliseReason( $reason );
        return $reason !== '' && in_array( $reason, $this->reasons, true );
    }

    /**
     * Counts the reports by reason. A member counts once, with the last reason he gave; reports without a member
     * (user id 0, anonymous) and reports of a reason that is no longer configured do not count.
     *
     * @param array $reports each array( 'user_id' => int, 'reason' => string, 'created' => int )
     * @return array( 'members' => int, 'reasons' => array( reason => count ) ), reasons in their order of precedence
     */
    public function tally( array $reports )
    {
        $byMember = array();
        foreach ( $reports as $report )
        {
            $userID = isset( $report['user_id'] ) ? (int)$report['user_id'] : 0;
            $reason = isset( $report['reason'] ) ? self::normaliseReason( $report['reason'] ) : '';
            if ( $userID <= 0 || !$this->isReason( $reason ) )
                continue;
            $created = isset( $report['created'] ) ? (int)$report['created'] : 0;
            if ( !isset( $byMember[$userID] ) || $created >= $byMember[$userID]['created'] )
                $byMember[$userID] = array( 'reason' => $reason, 'created' => $created );
        }
        $counts = array();
        foreach ( $this->reasons as $reason )
            $counts[$reason] = 0;
        foreach ( $byMember as $entry )
            $counts[$entry['reason']]++;
        return array( 'members' => count( $byMember ), 'reasons' => $counts );
    }

    /**
     * The reason with the most reports; on a tie, the one listed first. null when there are no reports.
     *
     * @param array $counts reason => count, as tally() returns them
     * @return string|null
     */
    public function majorityReason( array $counts )
    {
        $best = null;
        $bestCount = 0;
        foreach ( $this->reasons as $reason )
        {
            $count = isset( $counts[$reason] ) ? (int)$counts[$reason] : 0;
            if ( $count > $bestCount )
            {
                $best = $reason;
                $bestCount = $count;
            }
        }
        return $best;
    }

    /**
     * Whether the reports call for an action now, and which reason. Nothing happens while an earlier action on the
     * story is in force (not reverted): the moderator has been told and decides.
     *
     * @param array $tally as tally() returns it
     * @param bool $actionInForce
     * @return string|null the winning reason, or null when nothing is to be done
     */
    public function decide( array $tally, $actionInForce )
    {
        if ( $actionInForce )
            return null;
        if ( !isset( $tally['members'] ) || (int)$tally['members'] < $this->threshold )
            return null;
        return $this->majorityReason( isset( $tally['reasons'] ) ? $tally['reasons'] : array() );
    }

    /**
     * What a reason does. A move without a target, and a demote without one, are a flag: nothing is changed.
     *
     * @param string $reason
     * @return array( 'action' => move|hide|demote|flag, 'target' => node id, 0 when none )
     */
    public function actionFor( $reason )
    {
        $reason = self::normaliseReason( $reason );
        $config = isset( $this->actions[$reason] ) && is_array( $this->actions[$reason] ) ? $this->actions[$reason] : array();
        $action = isset( $config['action'] ) ? strtolower( trim( (string)$config['action'] ) ) : self::ACTION_FLAG;
        $target = isset( $config['target'] ) ? max( 0, (int)$config['target'] ) : 0;
        if ( !in_array( $action, array( self::ACTION_MOVE, self::ACTION_HIDE, self::ACTION_DEMOTE, self::ACTION_FLAG ), true ) )
            $action = self::ACTION_FLAG;
        if ( ( $action === self::ACTION_MOVE || $action === self::ACTION_DEMOTE ) && $target === 0 )
            $action = self::ACTION_FLAG;
        if ( $action === self::ACTION_HIDE || $action === self::ACTION_FLAG )
            $target = 0;
        return array( 'action' => $action, 'target' => $target );
    }

    /**
     * The width of a reason's bar in the mail, 0 to 100, against the threshold (or the largest count above it).
     *
     * @param int $count
     * @param array $counts all counts
     * @return int
     */
    public function barPercent( $count, array $counts )
    {
        $max = max( $this->threshold, $counts ? max( array_map( 'intval', $counts ) ) : 0 );
        return $max > 0 ? (int)min( 100, round( 100 * max( 0, (int)$count ) / $max ) ) : 0;
    }
}
