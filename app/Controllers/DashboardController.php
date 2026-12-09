<?php

/**
 * Controller Dashboard IVYVET.
 */
class DashboardController extends Controller
{
    protected $dashboardModel;

    public function __construct()
    {
        $this->dashboardModel = new Dashboard();
    }

    /**
     * Lấy dữ liệu tổng quan Dashboard.
     */
    public function index()
    {
        try {
            $this->checkToken();

            $result = Dashboard::getDashboard();

            return $this->json($result);

        } catch (Exception $e) {
            return $this->json([], 'error', $e->getMessage());
        }
    }
}