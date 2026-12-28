<?php

/**
 * @package NRDFacebookImporter
 */

/*
    Plugin Name: NRD Facebook Importer
    Plugin URI: https://northrankdigital.com
    Description: Import facebook events from a facebook page
    Version: 3.0.0-beta1
    Requires PHP: 8.0
    Author: North Rank Digital
    Author URI: https://northrankdigital.com
    License: GPLv2 or later
    Text Domain: NRDFacebookImporter
*/

/*
    This program is free software; you can redistribute it and/or
    modify it under the terms of the GNU General Public License
    as published by the Free Software Foundation; either version 2
    of the License, or (at your option) any later version.

    This program is distributed in the hope that it will be useful,
    but WITHOUT ANY WARRANTY; without even the implied warranty of
    MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the
    GNU General Public LIcense for more details.

    You should have received a copy of the GNU General Public License
    alon with this program; if not, write to the Free Software
    Foundation, Inc., 51 Franklin Street, Fifth Floor, Boston, MA 02110-1301, USA.

    Copyright 2005-2015 Automattic, Inc
*/


// If this file is called directly abort!!
defined( 'ABSPATH' ) || die( '404 NOT FOUND' );

// A second copy in another folder (say, a branch zip uploaded beside the real one).
// would break the site. Stand down and say so. Nothing may be declared before this.
if ( plugin_basename( __FILE__ ) !== 'nrd-facebook-importer/nrd-facebook-importer.php'
    && in_array( 'nrd-facebook-importer/nrd-facebook-importer.php', (array) get_option( 'active_plugins', array() ), true ) ) {
    add_action(
        'admin_notices',
        function () {
    echo '<div class="notice notice-error"><p>A second copy of NRD Facebook Importer is switched on and is doing nothing. '
        . 'Delete neither from this screen: ask your web developer to remove the extra folder.</p></div>';
    }
        );
    return;
}

// Require once the Composer Autoload.
if ( file_exists( __DIR__ . '/vendor/autoload.php' ) ) {
    require_once __DIR__ . '/vendor/autoload.php';
}

// Define CONSTANTS.
define( 'NRDFI_VERSION', '3.0.0-beta1' );
define( 'NRDFI_PATH', plugin_dir_path( __FILE__ ) );
define( 'NRDFI_URL', plugin_dir_url( __FILE__ ) );
define( 'NRDFI_NAME', plugin_basename( __FILE__ ) );

require 'plugin-update-checker/plugin-update-checker.php';

$myUpdateChecker = \YahnisElsts\PluginUpdateChecker\v5\PucFactory::buildUpdateChecker(
    'https://github.com/NorthRankDigital/nrd-facebook-importer',
    __FILE__,
    'nrd-facebook-importer'
);

register_activation_hook( __FILE__, array( \NrdFacebookImporter\Inc\Base\Activate::class, 'activate' ) );
register_deactivation_hook( __FILE__, array( \NrdFacebookImporter\Inc\Base\Deactivate::class, 'deactivate' ) );

/**
 * Initialize all the core classes of the plugin.
 */
if ( class_exists( 'NrdFacebookImporter\\Inc\\Init' ) ) {
    NrdFacebookImporter\Inc\Init::register_services();
}
