<?php
declare(strict_types=1);

namespace Mconnect\FailedPaymentLog\ViewModel;

use Magento\Framework\App\RequestInterface;
use Magento\Framework\Stdlib\DateTime\TimezoneInterface;
use Magento\Framework\UrlInterface;
use Magento\Framework\View\Element\Block\ArgumentInterface;
use Mconnect\FailedPaymentLog\Model\Config;
use Mconnect\FailedPaymentLog\Model\ResourceModel\FailedPayment as FailedPaymentResource;
use Mconnect\FailedPaymentLog\Model\ResourceModel\FailedPayment\Collection;
use Mconnect\FailedPaymentLog\Model\ResourceModel\FailedPayment\CollectionFactory;

class FailedPayments implements ArgumentInterface
{
    public const PAGE_SIZE = 50;
    public const TOP_LIMIT = 10;
    private const ROUTE = 'mconnect_failedpayment/log/index';
    private const PERIODS = ['24h' => 86400, '7d' => 604800, '30d' => 2592000, 'all' => 0];

    /** @var CollectionFactory */
    private $collectionFactory;

    /** @var FailedPaymentResource */
    private $resource;

    /** @var RequestInterface */
    private $request;

    /** @var UrlInterface */
    private $urlBuilder;

    /** @var TimezoneInterface */
    private $timezone;

    /** @var Config */
    private $config;

    /** @var Collection|null */
    private $collection;

    public function __construct(
        CollectionFactory $collectionFactory,
        FailedPaymentResource $resource,
        RequestInterface $request,
        UrlInterface $urlBuilder,
        TimezoneInterface $timezone,
        Config $config
    ) {
        $this->collectionFactory = $collectionFactory;
        $this->resource = $resource;
        $this->request = $request;
        $this->urlBuilder = $urlBuilder;
        $this->timezone = $timezone;
        $this->config = $config;
    }

    public function isModuleEnabled(): bool
    {
        return $this->config->isEnabled();
    }

    /**
     * @return array<string, string>
     */
    public function getPeriodOptions(): array
    {
        return [
            '24h' => (string)__('Last 24 hours'),
            '7d' => (string)__('Last 7 days'),
            '30d' => (string)__('Last 30 days'),
            'all' => (string)__('All'),
        ];
    }

    /**
     * @return array{period: string, ip: string, email: string, quote: string, method: string}
     */
    public function getFilters(): array
    {
        $period = (string)$this->request->getParam('period', '24h');
        $quote = trim((string)$this->request->getParam('quote', ''));
        return [
            'period' => isset(self::PERIODS[$period]) ? $period : '24h',
            'ip' => substr(trim((string)$this->request->getParam('ip', '')), 0, 45),
            'email' => substr(trim((string)$this->request->getParam('email', '')), 0, 255),
            'quote' => ctype_digit($quote) ? $quote : '',
            'method' => substr(trim((string)$this->request->getParam('method', '')), 0, 128),
        ];
    }

    public function getSinceUtc(): ?string
    {
        $seconds = self::PERIODS[$this->getFilters()['period']];
        return $seconds > 0 ? gmdate('Y-m-d H:i:s', time() - $seconds) : null;
    }

    public function getTotal(): int
    {
        return (int)$this->getBaseCollection()->getSize();
    }

    public function getCurrentPage(): int
    {
        $page = (int)$this->request->getParam('p', 1);
        $last = $this->getLastPage();
        if ($page < 1) {
            return 1;
        }
        return $page > $last ? $last : $page;
    }

    public function getLastPage(): int
    {
        return max(1, (int)ceil($this->getTotal() / self::PAGE_SIZE));
    }

    public function getRows(): Collection
    {
        $collection = $this->getBaseCollection();
        $collection->setPageSize(self::PAGE_SIZE);
        $collection->setCurPage($this->getCurrentPage());
        return $collection;
    }

    /**
     * Top values for the selected period, ignoring the other filters.
     *
     * @return array<int, array{value: string, label: string, cnt: int}>
     */
    public function getTop(string $column): array
    {
        return $this->resource->getTop($column, $this->getSinceUtc(), self::TOP_LIMIT);
    }

    /**
     * @param array<string, string|int> $override
     */
    public function getUrl(array $override = []): string
    {
        $params = array_merge($this->getFilters(), ['p' => 1], $override);
        $params = array_filter($params, function ($value) {
            return $value !== '' && $value !== null;
        });
        return $this->urlBuilder->getUrl(self::ROUTE, ['_query' => $params]);
    }

    public function getFormAction(): string
    {
        return $this->urlBuilder->getUrl(self::ROUTE);
    }

    public function formatDate(?string $createdAtUtc): string
    {
        if (!$createdAtUtc) {
            return '';
        }
        try {
            return (string)$this->timezone->formatDateTime(
                new \DateTime($createdAtUtc, new \DateTimeZone('UTC')),
                \IntlDateFormatter::MEDIUM,
                \IntlDateFormatter::MEDIUM
            );
        } catch (\Throwable $e) {
            return $createdAtUtc . ' UTC';
        }
    }

    /**
     * @param mixed $amount
     * @param mixed $currency
     */
    public function formatAmount($amount, $currency): string
    {
        if ($amount === null || $amount === '') {
            return '';
        }
        return trim(number_format((float)$amount, 2, '.', ',') . ' ' . (string)$currency);
    }

    private function getBaseCollection(): Collection
    {
        if ($this->collection === null) {
            $filters = $this->getFilters();
            $collection = $this->collectionFactory->create();
            $since = $this->getSinceUtc();
            if ($since !== null) {
                $collection->addFieldToFilter('created_at', ['gteq' => $since]);
            }
            if ($filters['ip'] !== '') {
                $collection->addFieldToFilter('ip', $filters['ip']);
            }
            if ($filters['email'] !== '') {
                $email = $filters['email'];
                $hash = preg_match('/^[a-f0-9]{64}$/', $email) ? $email : hash('sha256', strtolower($email));
                $collection->addFieldToFilter('email_hash', $hash);
            }
            if ($filters['quote'] !== '') {
                $collection->addFieldToFilter('quote_id', (int)$filters['quote']);
            }
            if ($filters['method'] !== '') {
                $collection->addFieldToFilter('payment_method', $filters['method']);
            }
            $collection->setOrder('created_at', Collection::SORT_ORDER_DESC);
            $collection->addOrder('entity_id', Collection::SORT_ORDER_DESC);
            $this->collection = $collection;
        }
        return $this->collection;
    }
}
