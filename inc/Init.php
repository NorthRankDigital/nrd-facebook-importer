<?php

/**
 * @package NRDFacebookImporter
 */

namespace NrdFacebookImporter\Inc;

final class Init {


    /**
     * Store all the classes inside an array
     *
     * @return array full list of classes
     */
    public static function get_services() {
    return array(
        Pages\Settings::class,
        Base\Enqueue::class,
        Base\SettingsLinks::class,
        Base\SchedulerController::class,
        Base\UserEdits::class,
        Admin\Screens::class,
        Admin\Forms::class,
        Front\Block::class,
        Front\Schema::class,
        Base\AdminNotices::class,
        Base\Lifecycle::class,
    );
    }

    /**
     *  Loop through the classes, initialize them,
     *  and call the register method if it exists
     *
     * @return
     */
    public static function register_services() {
    foreach ( self::get_services() as $class ) {
        $service = self::instantiate( $class );
        if ( method_exists( $service, 'register' ) ) {
        $service->register();
        }
    }
    }

    /**
     * Initialize the class
     *
     * @param class $class      class from the services array
     * @return class instance   new instance of the class
     */
    private static function instantiate( $service_class ) {
    return new $service_class();
    }
}
