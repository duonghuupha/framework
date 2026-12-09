
<?php
/**
 * Model báo cáo thu tổng hợp theo ngày.
 * Nguồn dữ liệu: sellers và receipts.
 */
class ReportReceipts extends Model
{
    protected static string $table = 'receipts';

    /**
     * Báo cáo thu tất cả khách hàng, nhóm theo ngày.
     */
    public static function reportReceipts(array $params = []): array
    {
        $page = max(1, (int)($params['page'] ?? 1));
        $limit = max(1, min(200, (int)($params['limit'] ?? 20)));
        $offset = ($page - 1) * $limit;

        $search = $params['search'] ?? [];

        $code = trim((string)($search['code'] ?? ''));
        $customer = trim((string)($search['customer'] ?? ''));
        $dateStart = trim((string)($search['date_start'] ?? ''));
        $dateEnd = trim((string)($search['date_end'] ?? ''));

        // Hợp nhất hóa đơn bán hàng và phiếu thu công nợ.
        $table = "(
            SELECT
                s.id AS transaction_id,
                s.code,
                s.customer_id,
                c.name AS customer_name,
                c.phone AS customer_phone,
                s.created_at,
                'seller' AS transaction_type,
                s.final_amount AS incurred_amount,
                s.paid_amount AS paid_amount
            FROM sellers s
            LEFT JOIN customers c ON c.id = s.customer_id
            WHERE s.active = 0

            UNION ALL

            SELECT
                r.id AS transaction_id,
                r.code,
                r.customer_id,
                c.name AS customer_name,
                c.phone AS customer_phone,
                r.created_at,
                'receipt' AS transaction_type,
                0 AS incurred_amount,
                r.total_amount AS paid_amount
            FROM receipts r
            LEFT JOIN customers c ON c.id = r.customer_id
            WHERE r.status = 1
                AND r.types = 'debt'
        ) AS receipt_history";

        $conditions = [];
        $queryParams = [];

        // Tìm kiếm mã hóa đơn hoặc mã phiếu thu.
        if ($code !== '') {
            $conditions[] = 'code LIKE ?';
            $queryParams[] = '%' . $code . '%';
        }

        // Tìm kiếm khách hàng.
        if ($customer !== '') {
            $conditions[] = '(customer_name LIKE ? OR customer_phone LIKE ?)';
            $queryParams[] = '%' . $customer . '%';
            $queryParams[] = '%' . $customer . '%';
        }

        // Lọc từ ngày.
        if ($dateStart !== '') {
            $conditions[] = 'DATE(created_at) >= ?';
            $queryParams[] = $dateStart;
        }

        // Lọc đến ngày.
        if ($dateEnd !== '') {
            $conditions[] = 'DATE(created_at) <= ?';
            $queryParams[] = $dateEnd;
        }

        $whereSql = !empty($conditions)
            ? ' WHERE ' . implode(' AND ', $conditions)
            : '';

        // Đếm số ngày có giao dịch sau khi lọc.
        $countSql = "
            SELECT COUNT(*) AS total
            FROM (
                SELECT DATE(created_at) AS report_date
                FROM {$table}
                {$whereSql}
                GROUP BY DATE(created_at)
            ) AS grouped_days
        ";

        $countResult = self::dynamicQuery($countSql, $queryParams);
        $total = (int)($countResult[0]['total'] ?? 0);

        // Tổng hợp giao dịch theo ngày.
        $dataSql = "
            SELECT
                DATE(created_at) AS report_date,

                COUNT(*) AS transaction_count,

                SUM(
                    CASE
                        WHEN transaction_type = 'seller' THEN 1
                        ELSE 0
                    END
                ) AS invoice_count,

                SUM(
                    CASE
                        WHEN transaction_type = 'receipt' THEN 1
                        ELSE 0
                    END
                ) AS receipt_count,

                COALESCE(SUM(incurred_amount), 0) AS incurred_amount,

                COALESCE(SUM(paid_amount), 0) AS paid_amount

            FROM {$table}
            {$whereSql}

            GROUP BY DATE(created_at)
            ORDER BY DATE(created_at) DESC

            LIMIT {$limit} OFFSET {$offset}
        ";

        $rows = self::dynamicQuery($dataSql, $queryParams);

        return [
            'pagination' => [
                'page' => $page,
                'limit' => $limit,
                'total' => $total,
                'total_pages' => $total > 0
                    ? (int)ceil($total / $limit)
                    : 0,
            ],
            'rows' => $rows,
        ];
    }
}
