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
     * Chỉ lấy hóa đơn bán hàng có phát sinh thanh toán và phiếu thu hợp lệ.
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

        /*
         * Hợp nhất hai nguồn giao dịch:
         * - Hóa đơn: active = 0 và paid_amount > 0.
         * - Phiếu thu: status = 1, types = 'debt' và total_amount > 0.
         *
         * Không cộng seller_payments vì paid_amount của sellers đã chứa
         * số tiền thanh toán, tránh tính trùng.
         */
        $table = "(
            SELECT
                s.id AS transaction_id,
                s.code AS code,
                s.customer_id,
                c.name AS customer_name,
                c.phone AS customer_phone,
                s.created_at,
                'seller' AS transaction_type,
                0 AS receipt_amount,
                COALESCE(s.paid_amount, 0) AS seller_amount
            FROM sellers s
            LEFT JOIN customers c ON c.id = s.customer_id
            WHERE s.active = 0
                AND COALESCE(s.paid_amount, 0) > 0

            UNION ALL

            SELECT
                r.id AS transaction_id,
                r.code AS code,
                r.customer_id,
                c.name AS customer_name,
                c.phone AS customer_phone,
                r.created_at,
                'receipt' AS transaction_type,
                COALESCE(r.total_amount, 0) AS receipt_amount,
                0 AS seller_amount
            FROM receipts r
            LEFT JOIN customers c ON c.id = r.customer_id
            WHERE r.status = 1
                AND r.types = 'debt'
                AND COALESCE(r.total_amount, 0) > 0
        ) AS receipt_history";

        // Điều kiện tìm kiếm áp dụng chung cho cả hai nguồn.
        $conditions = [];
        $queryParams = [];

        if ($code !== '') {
            $conditions[] = 'code LIKE ?';
            $queryParams[] = '%' . $code . '%';
        }

        if ($customer !== '') {
            $conditions[] = '(customer_name LIKE ? OR customer_phone LIKE ?)';
            $queryParams[] = '%' . $customer . '%';
            $queryParams[] = '%' . $customer . '%';
        }

        if ($dateStart !== '') {
            $conditions[] = 'DATE(created_at) >= ?';
            $queryParams[] = $dateStart;
        }

        if ($dateEnd !== '') {
            $conditions[] = 'DATE(created_at) <= ?';
            $queryParams[] = $dateEnd;
        }

        $whereSql = !empty($conditions)
            ? ' WHERE ' . implode(' AND ', $conditions)
            : '';

        // Đếm tổng số ngày có giao dịch sau khi áp dụng bộ lọc.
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

        // Tổng hợp số lượng giao dịch và số tiền theo từng ngày.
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

                COALESCE(SUM(receipt_amount), 0) AS receipt_amount,
                COALESCE(SUM(seller_amount), 0) AS seller_amount,

                COALESCE(
                    SUM(receipt_amount + seller_amount),
                    0
                ) AS total_amount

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