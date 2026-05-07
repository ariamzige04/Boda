<?php

if (! defined('ABSPATH')) {
    exit;
}

class EER_Plugin
{
    protected static $instance = null;
    protected $admin;
    protected $frontend;
    protected $privacy;

    public static function instance()
    {
        if (null === self::$instance) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    protected function __construct()
    {
        $this->admin    = new EER_Admin();
        $this->frontend = new EER_Frontend();
        $this->privacy  = new EER_Privacy();

        $this->admin->hooks();
        $this->frontend->hooks();
        $this->privacy->hooks();
    }
}
