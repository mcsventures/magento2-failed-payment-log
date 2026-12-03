<?php
declare(strict_types=1);

namespace Mconnect\FailedPaymentLog\Model;

use Magento\Framework\App\Config\ScopeConfigInterface;

/**
 * The log is store-wide, so every value is read at default scope.
 */
class Config
{
    private const PREFIX = 'mconnect_failed_payment_log/';
    private const XML_PATH_GENERAL_EMAIL = 'trans_email/ident_general/email';

    /** @var ScopeConfigInterface */
    private $scopeConfig;

    public function __construct(ScopeConfigInterface $scopeConfig)
    {
        $this->scopeConfig = $scopeConfig;
    }

    public function isEnabled(): bool
    {
        return $this->scopeConfig->isSetFlag(self::PREFIX . 'general/enabled');
    }

    public function isMaskEmail(): bool
    {
        return $this->scopeConfig->isSetFlag(self::PREFIX . 'general/mask_email');
    }

    public function isAlertEnabled(): bool
    {
        return $this->isEnabled() && $this->scopeConfig->isSetFlag(self::PREFIX . 'alert/enabled');
    }

    public function getAlertThreshold(): int
    {
        return $this->positiveInt('alert/threshold', 10);
    }

    public function getAlertWindowMinutes(): int
    {
        return $this->positiveInt('alert/window_minutes', 15);
    }

    public function getAlertCooldownMinutes(): int
    {
        return $this->positiveInt('alert/cooldown_minutes', 60);
    }

    public function getRetentionDays(): int
    {
        return $this->positiveInt('log/retention_days', 30);
    }

    public function getSenderIdentity(): string
    {
        $value = trim((string)$this->scopeConfig->getValue(self::PREFIX . 'alert/sender'));
        return $value !== '' ? $value : 'general';
    }

    /**
     * @return string[]
     */
    public function getRecipients(): array
    {
        $result = [];
        foreach (explode(',', (string)$this->scopeConfig->getValue(self::PREFIX . 'alert/recipients')) as $email) {
            $email = trim($email);
            if ($email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $result[] = $email;
            }
        }
        if (!$result) {
            $fallback = trim((string)$this->scopeConfig->getValue(self::XML_PATH_GENERAL_EMAIL));
            if ($fallback !== '' && filter_var($fallback, FILTER_VALIDATE_EMAIL)) {
                $result[] = $fallback;
            }
        }
        return array_values(array_unique($result));
    }

    private function positiveInt(string $path, int $default): int
    {
        $value = (int)$this->scopeConfig->getValue(self::PREFIX . $path);
        return $value > 0 ? $value : $default;
    }
}
