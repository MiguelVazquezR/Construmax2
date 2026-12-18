<?php

namespace App\Http\Controllers;

use App\Actions\Notifications\DispatchNotificationAction;
use App\Http\Controllers\Controller;
use App\Models\Budget;
use App\Services\Costs\CostService;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Illuminate\Http\RedirectResponse;

class CostController extends Controller
{
    public function __construct(
        private readonly CostService $costService,
        private readonly DispatchNotificationAction $dispatchNotification,
    ) {}

    public function index(Request $request): Response
    {
        if (!$request->user()->can('costs.index')) {
            abort(403);
        }

        $budgets = $this->costService->getBudgetsForCosting($request->all());

        return Inertia::render('Costs/Index', [
            'budgets' => $budgets,
            'filters' => $request->only(['search', 'catalog', 'branch', 'statuses']),
            'ticketStatuses' => CostService::TICKET_STATUSES,
            'defaultTicketStatuses' => CostService::DEFAULT_TICKET_STATUSES,
            'canTransfer' => $request->user()->can('costs.transfer'),
        ]);
    }

    public function show(Request $request, Budget $budget): Response
    {
        if (!$request->user()->can('costs.index')) {
            abort(403);
        }

        $budgetDetails = $this->costService->getBudgetCatalogDetails($budget);

        return Inertia::render('Costs/Show', [
            'budget' => $budgetDetails,
            'canCreateCatalog' => $request->user()->can('costs.create'),
            'canApprove' => $request->user()->can('costs.approve'),
            'canTransfer' => $request->user()->can('costs.transfer'),
        ]);
    }

    public function storeCatalog(Request $request, Budget $budget): RedirectResponse
    {
        if (!$request->user()->can('costs.create')) {
            abort(403);
        }

        $validated = $request->validate([
            'subtotal' => 'required|numeric|min:0',
            'iva' => 'required|numeric|min:0',
            'total' => 'required|numeric|min:0',
            'non_installation_labor' => 'nullable|numeric|min:0',
            'labor_utility' => 'nullable|numeric|min:0',
            'customer_notes' => 'nullable|string|max:2000',
            'items' => 'required|array|min:1',
            'items.*.type' => 'nullable|string|in:material,labor',
            'items.*.description' => 'required|string',
            'items.*.unit' => 'nullable|string',
            'items.*.technician' => 'nullable|string|max:255',
            'items.*.hours' => 'nullable|numeric|min:0',
            'items.*.rate' => 'nullable|numeric|min:0',
            'items.*.quantity' => 'required|numeric|min:0.01',
            'items.*.unit_price' => 'required|numeric|min:0',
            'items.*.total' => 'required|numeric|min:0',
        ]);

        $latestVersion = $budget->latestCatalog ? $budget->latestCatalog->version : 0;

        $catalog = $budget->catalogs()->create([
            'version' => $latestVersion + 1,
            'subtotal' => $validated['subtotal'],
            'iva' => $validated['iva'],
            'total' => $validated['total'],
            'non_installation_labor' => $validated['non_installation_labor'] ?? 0,
            'labor_utility' => $validated['labor_utility'] ?? 0,
            'customer_notes' => $validated['customer_notes'] ?? null,
            'status' => \App\Models\BudgetCatalog::STATUS_PENDING_APPROVAL,
        ]);

        $catalog->items()->createMany($validated['items']);

        // Update ticket status to Pendiente de aprobación
        if ($budget->ticket_id) {
            // Model update (not a mass update) so status_changed_at is stamped.
            $budget->ticket?->update(['status' => 'Pendiente de aprobación']);
        }

        return back()->with('success', 'Nueva versión del catálogo guardada correctamente. Queda pendiente de aprobación.');
    }

    /**
     * Update customer notes on the currently displayed catalog version.
     */
    public function updateCatalogNotes(Request $request, Budget $budget, \App\Models\BudgetCatalog $catalog): RedirectResponse
    {
        if (!$request->user()->can('costs.create')) {
            abort(403);
        }

        $validated = $request->validate([
            'customer_notes' => 'nullable|string|max:2000',
        ]);

        $catalog->update([
            'customer_notes' => $validated['customer_notes'] ?? null,
        ]);

        return back()->with('success', 'Notas para el cliente actualizadas en la versión actual.');
    }

    /**
     * Approve a cost catalog.
     */
    public function approveCatalog(Request $request, Budget $budget, \App\Models\BudgetCatalog $catalog): RedirectResponse
    {
        if (!$request->user()->can('costs.approve')) {
            abort(403);
        }

        if ($catalog->isApproved()) {
            return back()->with('info', 'Este catálogo ya fue aprobado anteriormente.');
        }

        $catalog->approve($request->user()->id);

        // Move ticket back to Catálogo status (approved)
        if ($budget->ticket_id) {
            $ticket = \App\Models\Ticket::find($budget->ticket_id);
            if ($ticket && $ticket->status === 'Pendiente de aprobación') {
                $ticket->update(['status' => 'Catálogo']);
            }
        }

        // Dispatch notification: catalog approved
        $this->dispatchNotification->catalogApproved($catalog);

        return back()->with('success', 'Catálogo de costos aprobado correctamente.');
    }

    public function print(Request $request, Budget $budget): Response
    {
        if (!$request->user()->can('costs.index')) {
            abort(403);
        }

        $budgetDetails = $this->costService->getBudgetCatalogDetails($budget);
        $version = $request->query('version');

        return Inertia::render('Costs/Print', [
            'budget' => $budgetDetails,
            'version' => $version,
        ]);
    }

    /**
     * Transfer a catalog to special costs authorization.
     */
    public function transferToSpecial(Request $request, Budget $budget, \App\Models\BudgetCatalog $catalog): RedirectResponse
    {
        if (!$request->user()->can('costs.transfer')) {
            abort(403);
        }

        $validated = $request->validate([
            'transfer_notes' => 'required|string|max:2000',
        ]);

        $catalog->update([
            'needs_special_authorization' => true,
            'transfer_notes' => $validated['transfer_notes'],
        ]);

        return back()->with('success', 'Catálogo transferido a costos especiales para autorización.');
    }

    public function printEmpenoFacil(Request $request, Budget $budget): Response
    {
        if (!$request->user()->can('costs.index')) {
            abort(403);
        }

        $budgetDetails = $this->costService->getBudgetCatalogDetails($budget);
        $version = $request->query('version');

        return Inertia::render('Costs/PrintEmpenoFacil', [
            'budget' => $budgetDetails,
            'version' => $version,
        ]);
    }
}
