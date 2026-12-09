
<?php
/**
 * Controller báo cáo thu.
 */
class ReportReceiptsController extends Controller
{
    protected $reportReceiptsModel;

    public function __construct()
    {
        $this->reportReceiptsModel = new ReportReceipts();
    }

    public function index()
    {
        try {
            $this->checkToken();

            $input = Input::all();
            $searchInput = $input['search'] ?? [];

            $dateStart = $this->normalizeReportDate(
                $searchInput['date_start'] ?? ''
            );

            $dateEnd = $this->normalizeReportDate(
                $searchInput['date_end'] ?? ''
            );

            if (
                $dateStart !== '' &&
                $dateEnd !== '' &&
                $dateStart > $dateEnd
            ) {
                return $this->json(
                    [],
                    'error',
                    'Ngày bắt đầu không được lớn hơn ngày kết thúc.'
                );
            }

            $params = [
                'page' => max(1, (int)($input['page'] ?? 1)),
                'limit' => max(
                    1,
                    min(200, (int)($input['limit'] ?? 20))
                ),
                'search' => [
                    'code' => trim(
                        (string)($searchInput['code'] ?? '')
                    ),
                    'customer' => trim(
                        (string)($searchInput['customer'] ?? '')
                    ),
                    'date_start' => $dateStart,
                    'date_end' => $dateEnd,
                ],
            ];

            $result = ReportReceipts::reportReceipts($params);

            return $this->json($result);

        } catch (Exception $e) {
            return $this->json(
                [],
                'error',
                $e->getMessage()
            );
        }
    }

    /**
     * Chuẩn hóa ngày về YYYY-MM-DD.
     */
    private function normalizeReportDate($value): string
    {
        $value = trim((string)$value);

        if ($value === '') {
            return '';
        }

        $formats = ['!Y-m-d', '!d/m/Y'];

        foreach ($formats as $format) {
            $date = DateTime::createFromFormat($format, $value);
            $errors = DateTime::getLastErrors();

            $valid = $date !== false
                && (
                    $errors === false ||
                    (
                        $errors['warning_count'] === 0 &&
                        $errors['error_count'] === 0
                    )
                );

            if ($valid) {
                $expectedFormat = $format === '!Y-m-d'
                    ? 'Y-m-d'
                    : 'd/m/Y';

                if ($date->format($expectedFormat) === $value) {
                    return $date->format('Y-m-d');
                }
            }
        }

        throw new InvalidArgumentException(
            'Ngày lọc không hợp lệ: ' . $value
        );
    }
}
