<?php
/**
 * The diggmoderation module: story reports, the moderator's confirmation page and the admin list.
 *
 * report and confirm are in [RoleSettings] PolicyOmitList (settings/site.ini.append.php): a visitor who is not
 * signed in is told to sign in, a member may report, and an operation needs diggmoderation/act, checked in the view.
 *
 * @copyright Copyright (C) 1998 - 2026 7x and the Exponential Foundation. All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 * @package sevenx_digg
 */

$Module = array( 'name' => 'Story moderation', 'variable_params' => false );

$ViewList = array();
$ViewList['report'] = array(
    'script' => 'report.php',
    'functions' => array(),
    'single_post_actions' => array( 'ReportButton' => 'Report' ),
    'post_action_parameters' => array( 'Report' => array( 'ContentObjectID' => 'ContentObjectID', 'Reason' => 'Reason' ) ),
    'params' => array() );

$ViewList['confirm'] = array(
    'script' => 'confirm.php',
    'functions' => array(),
    'single_post_actions' => array( 'ConfirmButton' => 'Confirm' ),
    'post_action_parameters' => array( 'Confirm' => array( 'TargetNodeID' => 'TargetNodeID' ) ),
    'params' => array( 'Token' ) );

$ViewList['list'] = array(
    'script' => 'list.php',
    'functions' => array( 'act' ),
    'default_navigation_part' => 'ezsetupnavigationpart',
    'single_post_actions' => array( 'OperationButton' => 'Operation' ),
    'post_action_parameters' => array( 'Operation' => array( 'ActionID' => 'ActionID', 'Operation' => 'Operation',
                                                             'TargetNodeID' => 'TargetNodeID' ) ),
    'unordered_params' => array( 'offset' => 'Offset' ),
    'params' => array() );

$FunctionList = array();
// Take, revert and change moderation actions, and see the reports
$FunctionList['act'] = array();
