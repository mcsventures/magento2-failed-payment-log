<?php
declare(strict_types=1);

namespace Mconnect\FailedPaymentLog\Model\ResourceModel;

use Magento\Framework\DB\Sql\Expression;
use Magento\Framework\Model\ResourceModel\Db\AbstractDb;

/**
 * All dates in mconnect_failed_payment_log are UTC ("Y-m-d H:i:s"), written explicitly.
 */
class FailedPayment extends AbstractDb
{
    public const TABLE = 'mconnect_failed_payment_log';

    protected function _construct()
    {
        $this->_init(self::TABLE, 'entity_id');
    }

    /**
     * @param array<string, mixed> $row
     */
    public function addRecord(array $row): void
    {
        $this->getConnection()->insert($this->getMainTable(), $row);
    }

    public function countSince(string $sinceUtc): int
    {
        $connection = $this->getConnection();
        $select = $connection->select()
            ->from($this->getMainTable(), ['cnt' => new Expression('COUNT(*)')])
            ->where('created_at >= ?', $sinceUtc);
        return (int)$connection->fetchOne($select);
    }

    public function countDistinctSince(string $column, string $sinceUtc): int
    {
        $this->assertGroupColumn($column);
        $connection = $this->getConnection();
        $select = $connection->select()
            ->from($this->getMainTable(), ['cnt' => new Expression('COUNT(DISTINCT ' . $column . ')')])
            ->where('created_at >= ?', $sinceUtc)
            ->where($column . ' IS NOT NULL')
            ->where($column . " <> ''");
        return (int)$connection->fetchOne($select);
    }

    /**
     * Top values of one column since a time (null = all time).
     * For email_hash, the stored (possibly masked) email is returned as "label".
     *
     * @return array<int, array{value: string, label: string, cnt: int}>
     */
    public function getTop(string $column, ?string $sinceUtc, int $limit): array
    {
        $this->assertGroupColumn($column);
        $connection = $this->getConnection();
        $label = $column === 'email_hash' ? new Expression('MAX(customer_email)') : new Expression('MAX(' . $column . ')');
        $select = $connection->select()
            ->from($this->getMainTable(), [
                'value' => $column,
                'label' => $label,
                'cnt' => new Expression('COUNT(*)'),
            ])
            ->where($column . ' IS NOT NULL')
            ->where($column . " <> ''")
            ->group($column)
            ->order('cnt DESC')
            ->limit($limit);
        if ($sinceUtc !== null) {
            $select->where('created_at >= ?', $sinceUtc);
        }
        $result = [];
        foreach ($connection->fetchAll($select) as $row) {
            $result[] = [
                'value' => (string)$row['value'],
                'label' => (string)$row['label'],
                'cnt' => (int)$row['cnt'],
            ];
        }
        return $result;
    }

    /**
     * Delete rows older than the cutoff in batches. Returns the number of deleted rows.
     */
    public function deleteOlderThan(string $beforeUtc, int $batchSize = 1000, int $maxBatches = 500): int
    {
        $connection = $this->getConnection();
        $table = $this->getMainTable();
        $deleted = 0;
        for ($i = 0; $i < $maxBatches; $i++) {
            $ids = $connection->fetchCol(
                $connection->select()
                    ->from($table, ['entity_id'])
                    ->where('created_at < ?', $beforeUtc)
                    ->order('entity_id ASC')
                    ->limit($batchSize)
            );
            if (!$ids) {
                break;
            }
            $deleted += (int)$connection->delete($table, ['entity_id IN (?)' => $ids]);
            if (count($ids) < $batchSize) {
                break;
            }
        }
        return $deleted;
    }

    private function assertGroupColumn(string $column): void
    {
        if (!in_array($column, ['ip', 'email_hash', 'quote_id', 'payment_method'], true)) {
            throw new \InvalidArgumentException('Unsupported column ' . $column);
        }
    }
}
