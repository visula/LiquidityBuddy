<?php

namespace App\Controllers;

/**
 * The Payment Plans page: every plan, one plan's installments, and cancel / reschedule.
 * All money-related rules live in PaymentPlanService; this class only reads requests and returns responses.
 */
class PaymentPlanController extends PaymentPlanService
{
    /** GET /payment-plans?type=&status= */
    public function index()
    {
        if (! session()->get('is_login')) {
            return redirect()->to(base_url('/login'));
        }

        $filters = [
            'type' => (string) $this->request->getGet('type'),
            'status' => (string) $this->request->getGet('status'),
        ];

        $data = [
            'StoredText' => ['Header' => 'Payment Plans', 'ScreenTitle' => 'Payment Plans', 'ErrorStatus' => 'Error Status: '],
            'Head' => $this->commonHead(),
            'CurrentID' => 'payment-plans',
            'filters' => $filters,
            'plans' => $this->planList($this->userAccess(), $filters),
        ];

        return view('PaymentPlans/index', $data);
    }

    /** GET /payment-plans/(:segment) */
    public function detail($planID = null)
    {
        if (! session()->get('is_login')) {
            return redirect()->to(base_url('/login'));
        }

        $result = $this->planDetail($this->userAccess(), (string) $planID);

        if (isset($result['error_id'])) {
            return redirect()->to(base_url('/payment-plans'))->with('status', $result['error_message'] ?? 'The payment plan was not found.');
        }

        $data = [
            'StoredText' => ['Header' => 'Payment Plan', 'ScreenTitle' => 'Payment Plan', 'ErrorStatus' => 'Error Status: '],
            'Head' => $this->commonHead(),
            'CurrentID' => 'payment-plans',
            'plan' => $result['data']['Plan'],
            'installments' => $result['data']['Installments'],
        ];

        return view('PaymentPlans/detail', $data);
    }

    /** POST /js-request/payment-plans/cancel  (plan_id) */
    public function cancel()
    {
        $userID = $this->apiUser();

        if ($userID === null) {
            return $this->apiUnauthorised();
        }

        $request_data = $this->handlePOSTBodyDataList();
        $requiredParameters = $this->handleRequiredParameters($request_data, ['plan_id']);

        if (isset($requiredParameters['error_id'])) {
            return $this->apiError($requiredParameters);
        }

        $result = $this->cancelPlan($userID, (string) $request_data['plan_id']);

        return $this->apiResult($result, 'Plan cancelled. Paid installments were kept.');
    }

    /** POST /js-request/payment-plans/reschedule  (plan_id, schedule_type, period, start_date) */
    public function reschedule()
    {
        $userID = $this->apiUser();

        if ($userID === null) {
            return $this->apiUnauthorised();
        }

        $request_data = $this->handlePOSTBodyDataList();
        $requiredParameters = $this->handleRequiredParameters($request_data, ['plan_id', 'period']);

        if (isset($requiredParameters['error_id'])) {
            return $this->apiError($requiredParameters);
        }

        $schedule = [
            'schedule_type' => $request_data['schedule_type'] ?? 'M',
            'period' => $request_data['period'],
            'start_date' => $request_data['start_date'] ?? '',
        ];

        $result = $this->reschedulePlan($userID, (string) $request_data['plan_id'], $schedule);

        return $this->apiResult($result, 'Plan rescheduled. Paid installments were kept.');
    }
}
