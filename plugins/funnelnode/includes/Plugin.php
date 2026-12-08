<?php

declare (strict_types = 1);
namespace FunnelNode;

defined( 'ABSPATH' ) || exit;
final class Plugin {
    private static ?Plugin $instance = null;

    private array $services = [];

    private bool $booted = false;

    private function __construct() {
    }

    public static function instance() : self {
        return self::$instance ??= new self();
    }

    public static function capability() : string {
        return (string) apply_filters( 'funnelnode_capability', 'manage_options' );
    }

    public function boot() : void {
        if ( $this->booted ) {
            return;
        }
        Migrations::maybe_run();
        foreach ( $this->service_classes() as $class ) {
            $service = new $class();
            $this->services[$class] = $service;
            if ( method_exists( $service, 'register' ) ) {
                $service->register();
            }
        }
        $this->booted = true;
        do_action( 'funnelnode_booted', $this );
    }

    public function get( string $class ) : ?object {
        return $this->services[$class] ?? null;
    }

    private function service_classes() : array {
        $services = [
            I18n::class,
            FunnelCpt::class,
            Jobs::class,
            Settings::class,
            Mailer::class,
            Api::class,
            Submissions::class,
            Stats::class,
            Privacy::class,
            ImportExport::class,
            Renderer::class,
            Block::class,
            Review::class
        ];
        if ( is_admin() ) {
            $services[] = Admin::class;
        }
        return $services;
    }

}
