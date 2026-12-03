<?php
declare(strict_types=1);

namespace Mconnect\FailedPaymentLog\Model;

use Magento\Backend\App\Area\FrontNameResolver;
use Magento\Framework\Mail\Template\TransportBuilder;
use Magento\Store\Model\Store;
use Psr\Log\LoggerInterface;

class SpikeAlertSender
{
    public const TEMPLATE_ID = 'mconnect_failed_payment_log_spike';

    /** @var TransportBuilder */
    private $transportBuilder;

    /** @var Config */
    private $config;

    /** @var LoggerInterface */
    private $logger;

    public function __construct(TransportBuilder $transportBuilder, Config $config, LoggerInterface $logger)
    {
        $this->transportBuilder = $transportBuilder;
        $this->config = $config;
        $this->logger = $logger;
    }

    /**
     * @param array<string, string> $vars
     */
    public function send(array $vars): bool
    {
        $recipients = $this->config->getRecipients();
        if (!$recipients) {
            $this->logger->warning('Spike alert not sent: no recipient configured and no General Contact email set');
            return false;
        }
        try {
            $this->transportBuilder
                ->setTemplateIdentifier(self::TEMPLATE_ID)
                ->setTemplateOptions([
                    'area' => FrontNameResolver::AREA_CODE,
                    'store' => Store::DEFAULT_STORE_ID,
                ])
                ->setTemplateVars($vars)
                ->setFromByScope($this->config->getSenderIdentity(), Store::DEFAULT_STORE_ID);
            foreach ($recipients as $email) {
                $this->transportBuilder->addTo($email);
            }
            $this->transportBuilder->getTransport()->sendMessage();
            $this->logger->info('Spike alert sent', ['failures' => $vars['failures'] ?? '', 'to' => implode(',', $recipients)]);
            return true;
        } catch (\Throwable $e) {
            $this->logger->error('Spike alert email failed: ' . $e->getMessage());
            return false;
        }
    }
}
