<?php

declare(strict_types=1);

namespace Buckmerce\NelloPay\Admin;

use Buckmerce\NelloPay\Background\Scheduler;
use Buckmerce\NelloPay\Persistence\Installer;
use Buckmerce\NelloPay\Persistence\PaymentLockStore;
use Buckmerce\NelloPay\Settings\Settings;

/** Site Health tests. Messages never include credential values. */
final class SiteHealth
{
    public function register(): void
    {
        add_filter('site_status_tests', array($this, 'tests'));
    }

    /**
     * @param array<string, mixed> $tests
     * @return array<string, mixed>
     */
    public function tests(array $tests): array
    {
        $tests['direct']['buckmerce_nellopay_configuration'] = array('label' => __('Nello Pay configuration', 'buckmerce-nellopay'), 'test' => array($this, 'test_configuration'));
        $tests['direct']['buckmerce_nellopay_background'] = array('label' => __('Nello Pay background processing', 'buckmerce-nellopay'), 'test' => array($this, 'test_background'));
        return $tests;
    }

    /** @return array<string, mixed> */
    public function test_configuration(): array
    {
        $settings = Settings::load();
        $status = ConfigurationStatus::evaluate($settings);
        $problems = array_values(array_filter($status['checks'], static fn (array $check): bool => in_array($check['result'], array(ConfigurationStatus::FAIL, ConfigurationStatus::WARN), true)));
        $details = implode(' ', array_map(static fn (array $check): string => $check['label'] . ('' !== $check['help'] ? ': ' . $check['help'] : '') . '.', $problems));
        if (! $settings->enabled() && ! self::has_open_payments() && ! Scheduler::has_work(Scheduler::pending_work())) {
            return $this->result('good', __('Nello Pay is not in use', 'buckmerce-nellopay'), __('The gateway is disabled and no bank payment is open.', 'buckmerce-nellopay'));
        }
        return match ($status['level']) {
            ConfigurationStatus::INCOMPLETE => $this->result('critical', __('Nello Pay configuration is incomplete', 'buckmerce-nellopay'), $details),
            ConfigurationStatus::ATTENTION => $this->result('recommended', __('Nello Pay needs attention', 'buckmerce-nellopay'), $details),
            ConfigurationStatus::DISABLED => $this->result('good', __('Nello Pay is disabled for new payments', 'buckmerce-nellopay'), __('Bank payments that already started are still processed.', 'buckmerce-nellopay')),
            default => $this->result('good', __('Nello Pay is configured', 'buckmerce-nellopay'), $settings->is_production() ? __('Production is ready to accept bank payments.', 'buckmerce-nellopay') : __('Sandbox is ready for test payments.', 'buckmerce-nellopay')),
        };
    }

    /** @return array<string, mixed> */
    public function test_background(): array
    {
        $settings = Settings::load();
        $checks = ConfigurationStatus::background_checks($settings);
        $failed = array_values(array_filter($checks, static fn (array $check): bool => ConfigurationStatus::FAIL === $check['result']));
        $warned = array_values(array_filter($checks, static fn (array $check): bool => ConfigurationStatus::WARN === $check['result']));
        $describe = static fn (array $list): string => implode(' ', array_map(static fn (array $check): string => $check['label'] . ('' !== $check['help'] ? ': ' . $check['help'] : '') . '.', $list));
        if (array() !== $failed) {
            return $this->result('critical', __('Bank payment updates cannot be finished in the background', 'buckmerce-nellopay'), $describe($failed));
        }
        if (array() !== $warned) {
            return $this->result('recommended', __('Nello Pay background processing needs attention', 'buckmerce-nellopay'), $describe($warned));
        }
        if (! Scheduler::maintenance_active($settings)) {
            return $this->result('good', __('Nello Pay background processing is idle', 'buckmerce-nellopay'), __('No bank payment needs processing.', 'buckmerce-nellopay'));
        }
        return $this->result('good', __('Nello Pay background processing is healthy', 'buckmerce-nellopay'), __('Webhook updates and reconciliation are running.', 'buckmerce-nellopay'));
    }

    private static function has_open_payments(): bool
    {
        return Installer::schema_is_current() && ( new PaymentLockStore() )->open_payments()['count'] > 0;
    }

    /** @return array<string, mixed> */
    private function result(string $status, string $label, string $description): array
    {
        return array(
            'label' => $label,
            'status' => $status,
            'badge' => array('label' => __('Payments', 'buckmerce-nellopay'), 'color' => 'critical' === $status ? 'red' : 'blue'),
            'description' => '<p>' . esc_html($description) . '</p>',
            'actions' => '<p><a href="' . esc_url(HealthPage::url()) . '">' . esc_html__('Open Nello Pay Health', 'buckmerce-nellopay') . '</a></p>',
            'test' => 'buckmerce_nellopay',
        );
    }
}
