<?php
declare(strict_types=1);

namespace Mconnect\FailedPaymentLog\Cron;

use Mconnect\FailedPaymentLog\Model\Config;
use Mconnect\FailedPaymentLog\Model\ResourceModel\FailedPayment as FailedPaymentResource;
use Psr\Log\LoggerInterface;

/**
 * Daily retention purge. Runs even when logging is switched off, so old rows still expire.
 */
class Purge
{
    /** @var Config */
    private $config;

    /** @var FailedPaymentResource */
    private $resource;

    /** @var LoggerInterface */
    private $logger;

    public function __construct(Config $config, FailedPaymentResource $resource, LoggerInterface $logger)
    {
        $this->config = $config;
        $this->resource = $resource;
        $this->logger = $logger;
    }

    public function execute(): void
    {
        try {
            $beforeUtc = gmdate('Y-m-d H:i:s', time() - $this->config->getRetentionDays() * 86400);
            $deleted = $this->resource->deleteOlderThan($beforeUtc);
            if ($deleted > 0) {
                $this->logger->info('Old failed payment rows removed', ['rows' => $deleted, 'before_utc' => $beforeUtc]);
            }
        } catch (\Throwable $e) {
            $this->logger->error('Failed payment log purge failed: ' . $e->getMessage());
        }
    }
}
