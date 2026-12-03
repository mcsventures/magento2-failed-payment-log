<?php
declare(strict_types=1);

namespace Mconnect\FailedPaymentLog\Cron;

use Magento\Framework\FlagManager;
use Magento\Framework\Stdlib\DateTime\TimezoneInterface;
use Mconnect\FailedPaymentLog\Model\Config;
use Mconnect\FailedPaymentLog\Model\ResourceModel\FailedPayment as FailedPaymentResource;
use Mconnect\FailedPaymentLog\Model\SpikeAlertSender;
use Psr\Log\LoggerInterface;

/**
 * Runs every 5 minutes. Counts failures in the window and sends one alert per cooldown.
 * The last alert time is kept in the core flag table, so a cache flush does not reset it.
 */
class CheckSpike
{
    public const FLAG_CODE = 'mconnect_failed_payment_log_last_alert';
    private const TOP_LIMIT = 5;

    /** @var Config */
    private $config;

    /** @var FailedPaymentResource */
    private $resource;

    /** @var SpikeAlertSender */
    private $sender;

    /** @var FlagManager */
    private $flagManager;

    /** @var TimezoneInterface */
    private $timezone;

    /** @var LoggerInterface */
    private $logger;

    public function __construct(
        Config $config,
        FailedPaymentResource $resource,
        SpikeAlertSender $sender,
        FlagManager $flagManager,
        TimezoneInterface $timezone,
        LoggerInterface $logger
    ) {
        $this->config = $config;
        $this->resource = $resource;
        $this->sender = $sender;
        $this->flagManager = $flagManager;
        $this->timezone = $timezone;
        $this->logger = $logger;
    }

    public function execute(): void
    {
        if (!$this->config->isAlertEnabled()) {
            return;
        }
        try {
            $now = time();
            $lastAlert = (int)$this->flagManager->getFlagData(self::FLAG_CODE);
            if ($lastAlert > 0 && $now - $lastAlert < $this->config->getAlertCooldownMinutes() * 60) {
                return;
            }

            $window = $this->config->getAlertWindowMinutes();
            $sinceUtc = gmdate('Y-m-d H:i:s', $now - $window * 60);
            $failures = $this->resource->countSince($sinceUtc);
            if ($failures < $this->config->getAlertThreshold()) {
                return;
            }

            $sent = $this->sender->send([
                'failures' => (string)$failures,
                'window_minutes' => (string)$window,
                'threshold' => (string)$this->config->getAlertThreshold(),
                'distinct_ips' => (string)$this->resource->countDistinctSince('ip', $sinceUtc),
                'distinct_carts' => (string)$this->resource->countDistinctSince('quote_id', $sinceUtc),
                'top_ips' => $this->formatTop($this->resource->getTop('ip', $sinceUtc, self::TOP_LIMIT)),
                'top_emails' => $this->formatTop($this->resource->getTop('email_hash', $sinceUtc, self::TOP_LIMIT)),
                'top_methods' => $this->formatTop($this->resource->getTop('payment_method', $sinceUtc, self::TOP_LIMIT)),
                'time' => $this->formatStoreTime($now),
                'cooldown_minutes' => (string)$this->config->getAlertCooldownMinutes(),
            ]);
            if ($sent) {
                $this->flagManager->saveFlag(self::FLAG_CODE, $now);
            }
        } catch (\Throwable $e) {
            $this->logger->error('Spike check failed: ' . $e->getMessage());
        }
    }

    /**
     * @param array<int, array{value: string, label: string, cnt: int}> $rows
     */
    private function formatTop(array $rows): string
    {
        if (!$rows) {
            return '(none)';
        }
        $lines = [];
        foreach ($rows as $row) {
            $lines[] = $row['label'] . ': ' . $row['cnt'];
        }
        return implode("\n", $lines);
    }

    private function formatStoreTime(int $timestamp): string
    {
        try {
            $date = new \DateTime('@' . $timestamp);
            $zone = (string)$this->timezone->getConfigTimezone();
            if ($zone !== '') {
                $date->setTimezone(new \DateTimeZone($zone));
            }
            return $date->format('Y-m-d H:i:s T');
        } catch (\Throwable $e) {
            return gmdate('Y-m-d H:i:s', $timestamp) . ' UTC';
        }
    }
}
