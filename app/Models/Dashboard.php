<?php

/**
 * Model Dashboard IVYVET.
 * Chỉ đọc dữ liệu thống kê và danh sách phục vụ Dashboard.
 */
class Dashboard extends Model
{
    protected static string $table = 'sellers';

    /**
     * Lấy toàn bộ dữ liệu Dashboard.
     */
    public static function getDashboard(): array
    {
        $today = date('Y-m-d');

        // Xác định thứ 2 và chủ nhật của tuần hiện tại.
        $weekStart = date('Y-m-d', strtotime('monday this week'));
        $weekEnd = date('Y-m-d', strtotime('sunday this week'));

        return [
            'summary' => self::getSummary($today),
            'latest_orders' => self::getLatestOrders(),
            'weekly_revenue' => self::getWeeklyRevenue($weekStart, $weekEnd),
        ];
    }

    /**
     * 4 thẻ thống kê Dashboard.
     */
    private static function getSummary(string $today): array
    {
        // Doanh thu và số đơn hàng trong ngày.
        $sql = "
            SELECT
                COUNT(*) AS total_orders,
                COALESCE(SUM(final_amount), 0) AS revenue_today
            FROM sellers
            WHERE DATE(created_at) = ?
        ";

        $result = self::dynamicQuery($sql, [$today]);
        $sales = $result[0] ?? [];

        // Số sản phẩm có tồn kho <= 5.
        // Bao gồm tồn kho bằng 0 và tồn kho âm.
        $stockSql = "
            SELECT COUNT(*) AS low_stock
            FROM products
            WHERE stock <= 5
              AND is_active = 1
        ";

        $stockResult = self::dynamicQuery($stockSql);

        // Tổng số khách hàng.
        $customerSql = "
            SELECT COUNT(*) AS total_customers
            FROM customers
        ";

        $customerResult = self::dynamicQuery($customerSql);

        return [
            'revenue_today' => (float)($sales['revenue_today'] ?? 0),
            'total_orders' => (int)($sales['total_orders'] ?? 0),
            'low_stock' => (int)($stockResult[0]['low_stock'] ?? 0),
            'total_customers' => (int)($customerResult[0]['total_customers'] ?? 0),
        ];
    }

    /**
     * Danh sách 10 đơn hàng mới nhất.
     */
    private static function getLatestOrders(): array
    {
        $sql = "
            SELECT
                s.id,
                s.code,
                s.customer_id,
                COALESCE(c.name, 'Khách lẻ') AS customer_name,
                s.total_amount,
                s.discount_amount,
                s.final_amount,
                s.paid_amount,
                s.debt_amount,
                s.status,
                s.created_at
            FROM sellers s
            LEFT JOIN customers c
                ON c.id = s.customer_id
            ORDER BY s.created_at DESC, s.id DESC
            LIMIT 10
        ";

        return self::dynamicQuery($sql);
    }

    /**
     * Doanh thu 7 ngày trong tuần.
     * Luôn trả đủ 7 ngày, kể cả ngày không có đơn hàng.
     */
    private static function getWeeklyRevenue(
        string $weekStart,
        string $weekEnd
    ): array {
        $sql = "
            SELECT
                DATE(created_at) AS report_date,
                COUNT(*) AS total_orders,
                COALESCE(SUM(final_amount), 0) AS revenue
            FROM sellers
            WHERE DATE(created_at) BETWEEN ? AND ?
            GROUP BY DATE(created_at)
            ORDER BY DATE(created_at) ASC
        ";

        $rows = self::dynamicQuery($sql, [$weekStart, $weekEnd]);

        // Đưa dữ liệu SQL về dạng [ngày => doanh thu].
        $revenueMap = [];

        foreach ($rows as $row) {
            $revenueMap[$row['report_date']] = [
                'revenue' => (float)$row['revenue'],
                'total_orders' => (int)$row['total_orders'],
            ];
        }

        $labels = [];
        $revenues = [];
        $orderCounts = [];
        $details = [];

        $start = new DateTime($weekStart);

        for ($i = 0; $i < 7; $i++) {
            $date = clone $start;
            $date->modify("+{$i} days");

            $dateKey = $date->format('Y-m-d');

            $revenue = $revenueMap[$dateKey]['revenue'] ?? 0;
            $totalOrders = $revenueMap[$dateKey]['total_orders'] ?? 0;

            $labels[] = $date->format('d/m');
            $revenues[] = $revenue;
            $orderCounts[] = $totalOrders;

            $details[] = [
                'date' => $dateKey,
                'label' => $date->format('d/m'),
                'revenue' => $revenue,
                'total_orders' => $totalOrders,
            ];
        }

        return [
            'week_start' => $weekStart,
            'week_end' => $weekEnd,
            'labels' => $labels,
            'revenues' => $revenues,
            'order_counts' => $orderCounts,
            'details' => $details,
        ];
    }
}