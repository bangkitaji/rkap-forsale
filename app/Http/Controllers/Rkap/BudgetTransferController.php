<?php

namespace App\Http\Controllers\Rkap;

use App\Enums\BudgetTransferStatus;
use App\Http\Controllers\Controller;
use App\Models\BudgetTransfer;
use App\Models\RkapBudgetItem;
use App\Models\RkapPeriod;
use App\Models\Setting;
use App\Queries\Rkap\BudgetTransferQuery;
use App\Services\BudgetTransferService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class BudgetTransferController extends Controller
{
    public function index(Request $request, BudgetTransferQuery $query): Response
    {
        $user = $request->user();
        abort_unless($user, 403);

        return Inertia::render('Rkap/BudgetTransferList', $query->listData($user, $request->only([
            'tab',
            'search',
            'status',
            'period_id',
            'page',
        ])));
    }

    public function create(Request $request, BudgetTransferQuery $query): Response
    {
        $user = $request->user();
        abort_unless($user, 403);

        $periodId = $request->query('period_id') ? (int) $request->query('period_id') : null;

        return Inertia::render('Rkap/BudgetTransferCreate', $query->createData($user, $periodId));
    }

    public function store(Request $request, BudgetTransferService $service): RedirectResponse
    {
        $user = $request->user();
        if (!$user || !$user->bureau_id) {
            return redirect()->back()->with('error', __('Anda harus terasosiasi dengan Biro untuk mengajukan transfer.'));
        }

        if (Setting::get('rkap_submission_status', 'open') === 'closed') {
            return redirect()->back()->with('error', __('Pengisian usulan RKAP sedang ditutup. Anda tidak dapat mengajukan transfer budget.'));
        }

        $validated = $request->validate([
            'period_id' => 'required|integer|exists:rkap_periods,id',
            'target_bureau_id' => 'required|integer|exists:bureaus,id',
            'notes' => 'nullable|string|max:500',
            'items' => 'required|array|min:1',
            'items.*.budget_item_id' => 'required|integer|exists:rkap_budget_items,id',
            'items.*.amount_transferred' => 'required|numeric|gt:0',
        ]);

        $period = RkapPeriod::find($validated['period_id']);
        if ($period && !$period->isOpen()) {
            return redirect()->back()->with('error', __('Periode RKAP tidak dalam status Open. Anda tidak dapat mengajukan transfer budget.'));
        }

        $itemsData = [];
        foreach ($validated['items'] as $row) {
            $bi = RkapBudgetItem::findOrFail((int) $row['budget_item_id']);
            $amount = (float) $row['amount_transferred'];
            if ($amount > (float) $bi->total_price) {
                return redirect()->back()->with('error', __('Nominal transfer untuk kegiatan ":description" melebihi budget yang tersedia.', ['description' => $bi->description]));
            }
            $itemsData[] = [
                'work_plan_id' => $bi->rkap_work_plan_id,
                'budget_item_id' => $bi->id,
                'amount_transferred' => $amount,
            ];
        }

        try {
            $transfer = $service->createTransfer(
                $user,
                (int) $validated['period_id'],
                (int) $validated['target_bureau_id'],
                $itemsData,
                $validated['notes'] ?? null
            );

            $msg = $transfer->isCrossDepartment()
                ? __('Pengajuan transfer budget antar departemen berhasil dibuat dan menunggu approval dari Kepala Departemen Anda.')
                : __('Pengajuan transfer budget berhasil dibuat dan menunggu approval dari biro tujuan.');

            return redirect()->route('rkap-budget-transfers')->with('success', $msg);
        } catch (\Throwable $e) {
            return redirect()->back()->with('error', $e->getMessage());
        }
    }

    public function review(Request $request, int $id, BudgetTransferQuery $query): Response
    {
        $user = $request->user();
        abort_unless($user, 403);

        return Inertia::render('Rkap/BudgetTransferReview', $query->reviewData($user, $id));
    }

    public function approve(Request $request, int $id, BudgetTransferService $service): RedirectResponse
    {
        $user = $request->user();
        $transfer = BudgetTransfer::with('period')->findOrFail($id);

        if (Setting::get('rkap_submission_status', 'open') === 'closed' || ($transfer->period && !$transfer->period->isOpen())) {
            return redirect()->back()->with('error', __('Pengisian usulan RKAP sedang ditutup atau periode tidak dalam status Open.'));
        }

        if (!$user || !$transfer->canBeReviewedBy($user)) {
            return redirect()->back()->with('error', __('Anda tidak memiliki wewenang untuk menyetujui transfer budget pada tahap ini.'));
        }

        try {
            $service->approveTransfer($transfer, $user, (string) $request->input('reviewNotes', ''));
            $newStatus = $transfer->fresh()->status;
            $msg = match ($newStatus) {
                BudgetTransferStatus::PendingTargetDept->value => __('Usulan transfer telah disetujui dan diteruskan ke Kepala Departemen Penerima.'),
                BudgetTransferStatus::PendingTargetBureau->value => __('Usulan transfer telah disetujui dan diteruskan ke Kepala Biro Penerima.'),
                BudgetTransferStatus::Approved->value => __('Transfer budget berhasil disetujui. Program kerja dan kegiatan beserta anggarannya telah dipindahkan ke Biro Penerima.'),
                default => __('Aksi approval transfer budget berhasil diproses.'),
            };

            return redirect()->route('rkap-budget-transfers')->with('success', $msg);
        } catch (\Throwable $e) {
            return redirect()->back()->with('error', $e->getMessage());
        }
    }

    public function reject(Request $request, int $id, BudgetTransferService $service): RedirectResponse
    {
        $user = $request->user();
        $transfer = BudgetTransfer::with('period')->findOrFail($id);

        if (Setting::get('rkap_submission_status', 'open') === 'closed' || ($transfer->period && !$transfer->period->isOpen())) {
            return redirect()->back()->with('error', __('Pengisian usulan RKAP sedang ditutup atau periode tidak dalam status Open.'));
        }

        if (!$user || !$transfer->canBeReviewedBy($user)) {
            return redirect()->back()->with('error', __('Anda tidak memiliki wewenang untuk menolak transfer budget pada tahap ini.'));
        }

        try {
            $service->rejectTransfer($transfer, $user, (string) $request->input('reviewNotes', ''));

            return redirect()->route('rkap-budget-transfers')->with('success', __('Transfer budget telah ditolak.'));
        } catch (\Throwable $e) {
            return redirect()->back()->with('error', $e->getMessage());
        }
    }

    public function cancel(Request $request, int $id, BudgetTransferService $service): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user, 403);

        try {
            $transfer = BudgetTransfer::findOrFail($id);
            $service->cancelTransfer($transfer, $user);

            return redirect()->route('rkap-budget-transfers')->with('success', __('Transfer berhasil dibatalkan.'));
        } catch (\Throwable $e) {
            return redirect()->back()->with('error', $e->getMessage());
        }
    }

    public function destroyZeroBudgetItem(Request $request, int $itemId, BudgetTransferService $service): RedirectResponse
    {
        $user = $request->user();
        if (!$user || !$user->isAdmin()) {
            return redirect()->back()->with('error', __('Hanya Administrator yang dapat menghapus record transfer budget Rp 0.'));
        }

        try {
            $service->deleteZeroBudgetTransferredItem($user, $itemId);

            return redirect()->back()->with('success', __('Record kegiatan ber-budget Rp 0 di Biro Asal telah berhasil dibersihkan.'));
        } catch (\Throwable $e) {
            return redirect()->back()->with('error', $e->getMessage());
        }
    }
}
