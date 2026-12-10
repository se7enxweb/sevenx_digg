<?php

// ## BEGIN COPYRIGHT, LICENSE AND WARRANTY NOTICE ##
// SOFTWARE NAME: Digg
// SOFTWARE RELEASE: 1.1
// COPYRIGHT NOTICE: Copyright (C) 1999-2014 7x
// SOFTWARE LICENSE: GNU General Public License v2.0
// NOTICE: >
//   This program is free software; you can redistribute it and/or
//   modify it under the terms of version 2.0  of the GNU General
//   Public License as published by the Free Software Foundation.
//
//   This program is distributed in the hope that it will be useful,
//   but WITHOUT ANY WARRANTY; without even the implied warranty of
//   MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
//   GNU General Public License for more details.
//
//   You should have received a copy of version 2.0 of the GNU General
//   Public License along with this program; if not, write to the Free
//   Software Foundation, Inc., 51 Franklin Street, Fifth Floor, Boston,
//   MA 02110-1301, USA.
//
//
// ## END COPYRIGHT, LICENSE AND WARRANTY NOTICE ##
//

class Dugg
{
    function __construct()
    {
    }

    function operatorList()
    {
        return array( 'dugg' );
    }

    function namedParameterPerOperator()
    {
        return true;
    }

    function namedParameterList()
    {
        return array( 'dugg' => array( 'objectID' => array( 'type'     => 'integer',
                                                                             'required' => true,
                                                                             'default'  => ''
                                                                           ),
                                       'userID'   => array( 'type'     => 'integer',
                                                                             'required' => true,
                                                                             'default'  => 0
                                                                           ) )
                               );
    }


    function modify( $tpl, $operatorName, $operatorParameters, &$rootNamespace, &$currentNamespace, &$operatorValue, &$namedParameters )
    {
        switch ( $operatorName )
        {
            case 'dugg':
            {
	            $ret = false;
                if ( isset( $namedParameters['objectID'] ) )
                    $objectID = $namedParameters['objectID'];

                if ( isset( $namedParameters['userID'] ) )
                    $userID = $namedParameters['userID'];
		    
                $info = new DiggInfoCollection();
        		$ret = $info->fetchCollectionDuggForObjectByUserID( $objectID, $userID );

                $operatorValue = $ret;
            } break;
        }
    }
}

?>