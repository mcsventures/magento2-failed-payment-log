<?php
declare(strict_types=1);

namespace Mconnect\FailedPaymentLog\Model;

use Magento\Framework\Model\AbstractModel;

class FailedPayment extends AbstractModel
{
    protected function _construct()
    {
        $this->_init(ResourceModel\FailedPayment::class);
    }
}
