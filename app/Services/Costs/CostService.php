<?php

namespace App\Services\Costs;

use App\Models\Budget;
use Illuminate\Pagination\LengthAwarePaginator;

class CostService
{
    /**
     * Ticket statuses available in the costs filter, in pipeline order.
     */
    public const TICKET_STATUSES = [
        'Borrador',
        'Por programar',
        'Programado',
        'Levantamiento',
        'Catálogo',
        'Pendiente de aprobación',
        'Proceso de ejecución',
        'Ejecutado',
        'Finalizado',
        'Facturado',
        'Pagado',
        'Cancelado',
    ];

    /**
     * Ticket statuses shown by default in the costs list. Billing and closing
     * statuses stay hidden until the user explicitly selects them.
     */
    public const DEFAULT_TICKET_STATUSES = [
        'Catálogo',
        'Pendiente de aprobación',
        'Proceso de ejecución',
        'Ejecutado',
    ];

    public function getBudgetsForCosting(array $filters): LengthAwarePaginator
    {
        $statuses = $this->resolveTicketStatuses($filters['statuses'] ?? null);

        return Budget::with(['ticket.customer', 'ticket.branch', 'ticket.contact', 'latestCatalog.approver'])
            ->whereHas('ticket', function ($query) use ($statuses) {
                if ($statuses === null) {
                    // "All statuses": cancelled tickets stay out of the costs area.
                    $query->where('status', '!=', 'Cancelado');

                    return;
                }

                $query->whereIn('status', $statuses);
            })
            ->when($filters['search'] ?? null, function ($query, $search) {
                $query->whereHas('ticket', function ($q) use ($search) {
                    $q->where('name', 'like', '%' . $search . '%')
                        ->orWhereHas('customer', function ($q) use ($search) {
                            $q->where('name', 'like', '%' . $search . '%');
                        })
                        // Search by folio location codes (folio format: #{id}-{region}-{country})
                        ->orWhereHas('branch', function ($q) use ($search) {
                            $q->where('region', 'like', '%' . $search . '%')
                                ->orWhere('country', 'like', '%' . $search . '%');
                        });

                    // Search by folio number (the id portion of the folio)
                    $folioDigits = preg_replace('/\D/', '', $search);
                    if ($folioDigits !== '') {
                        $q->orWhere('id', 'like', '%' . $folioDigits . '%');
                    }
                });
            })
            ->when(true, function ($query) use ($filters) {
                // Normalize: accept string or array, default to the same 3 states
                // the UI shows selected by default (without, pending, update)
                $catalogValues = $filters['catalog'] ?? ['without', 'pending', 'update'];
                $catalogValues = (array) $catalogValues;
                $catalogValues = array_filter($catalogValues);

                // Empty array or 'all' means no filter
                if (empty($catalogValues) || in_array('all', $catalogValues, true)) {
                    return;
                }

                $query->where(function ($q) use ($catalogValues) {
                    foreach ($catalogValues as $value) {
                        match ($value) {
                            'with'     => $q->orWhereHas('catalogs'),
                            'without'  => $q->orWhereDoesntHave('catalogs'),
                            'pending'  => $q->orWhereHas('latestCatalog', function ($sub) {
                                $sub->where('status', \App\Models\BudgetCatalog::STATUS_PENDING_APPROVAL);
                            }),
                            'update', 'pending_update' => $q->orWhereHas('latestCatalog', function ($sub) {
                                $sub->where('status', \App\Models\BudgetCatalog::STATUS_PENDING_UPDATE);
                            }),
                            'approved' => $q->orWhereHas('latestCatalog', function ($sub) {
                                $sub->where('status', \App\Models\BudgetCatalog::STATUS_APPROVED);
                            }),
                            default    => null,
                        };
                    }
                });
            })
            ->when($filters['branch'] ?? null, function ($query, $branch) {
                $query->whereHas('ticket.branch', function ($q) use ($branch) {
                    $q->where('branch_name', 'like', '%' . $branch . '%')
                        ->orWhere('unit', 'like', '%' . $branch . '%')
                        ->orWhere('country', 'like', '%' . $branch . '%')
                        ->orWhere('region', 'like', '%' . $branch . '%');
                });
            })
            ->orderBy('created_at', 'desc')
            ->paginate(15)
            ->through(function ($budget) {
                return [
                    'id'               => $budget->id,
                    'ticket_id'        => $budget->ticket->id ?? null,
                    'ticket_name'      => $budget->ticket->name ?? 'N/A',
                    'ticket_folio'     => $budget->ticket->folio ?? 'N/A',
                    'customer_name'    => $budget->ticket->customer->name ?? 'N/A',
                    'status'           => $budget->ticket->status ?? 'N/A',
                    'total_cost'       => $budget->latestCatalog
                        ? $budget->latestCatalog->total
                        : $budget->total_cost,
                    'currency'         => $budget->currency,
                    'concept_count'    => $budget->concepts()->count(),
                    'latest_version'   => $budget->latestCatalog ? $budget->latestCatalog->version : null,
                    'has_catalog'      => $budget->latestCatalog !== null,
                    'catalog_status'   => $budget->latestCatalog ? $budget->latestCatalog->status : null,
                    'catalog_status_label' => $budget->latestCatalog ? $budget->latestCatalog->statusLabel() : null,
                    'catalog_approved_by' => $budget->latestCatalog?->approver?->name ?? null,
                    'catalog_id'       => $budget->latestCatalog?->id ?? null,
                    'needs_special_authorization' => $budget->latestCatalog?->needs_special_authorization ?? false,
                    'branch_name'      => $budget->ticket->branch->branch_name ?? '—',
                    'branch_unit'      => $budget->ticket->branch->unit ?? '—',
                    'branch_country'   => $budget->ticket->branch->country ?? '—',
                    'branch_region'    => $budget->ticket->branch->region ?? '—',
                    'contact_name'     => $budget->ticket->contact->name ?? '—',
                    'ticket_important_note' => $budget->ticket->important_note ?? null,
                ];
            });
    }

    /**
     * Normalize the ticket status filter sent by the frontend.
     *
     * Returns null when every status should be shown, or the list of statuses
     * to include. Missing, empty or unknown values fall back to the defaults.
     *
     * @return array<int, string>|null
     */
    private function resolveTicketStatuses(mixed $value): ?array
    {
        $statuses = array_values(array_filter((array) ($value ?? self::DEFAULT_TICKET_STATUSES)));

        if (in_array('all', $statuses, true)) {
            return null;
        }

        $statuses = array_values(array_intersect($statuses, self::TICKET_STATUSES));

        return $statuses === [] ? self::DEFAULT_TICKET_STATUSES : $statuses;
    }

    public function getBudgetCatalogDetails(Budget $budget): array
    {
        $budget->load([
            'ticket.customer',
            'ticket.branch',
            'ticket.contact',
            'ticket.seller',
            'ticket.tasks.media',
            'ticket.media',
            'concepts',
            'catalogs.items',
            'catalogs.approver',
            'latestCatalog.items',
            'latestCatalog.approver',
            'media',
        ]);

        // Resolve technician user IDs to user+technician data
        $techIds = array_merge(
            array_map('intval', $budget->ticket->technicians ?? []),
            array_map('intval', $budget->ticket->assistant_technicians ?? [])
        );
        $technicians = collect();
        if (!empty($techIds)) {
            $technicians = \App\Models\User::whereIn('id', $techIds)
                ->with('technician')
                ->get()
                ->map(function ($user) {
                    return [
                        'id'               => $user->id,
                        'name'             => $user->name,
                        'email'            => $user->email,
                        'profile_photo_url' => $user->profile_photo_url,
                        'phone'            => $user->technician->phone ?? '',
                        'level'            => $user->technician->level ?? 'Encargado',
                        'status'           => $user->technician->status ?? 'N/A',
                        'rating_avg'       => $user->technician->rating_avg ?? 0,
                    ];
                });
        }

        // Collect all task evidence (media) across all tasks.
        // Preserve task order (natural insertion order of the eager-loaded relationship)
        // and, within each task, the manually recorded order_column.
        $taskEvidence = $budget->ticket->tasks->flatMap(function ($task) {
            return $task->media->map(function ($media) use ($task) {
                return [
                    'id'           => $media->id,
                    'task_id'      => $task->id,
                    'task_name'    => $task->name,
                    'task_status'  => $task->status,
                    'file_name'    => $media->file_name,
                    'mime_type'    => $media->mime_type,
                    'url'          => $media->getUrl(),
                    'order_column' => $media->order_column,
                    'created_at'   => $media->created_at?->toISOString(),
                ];
            });
        })->values();

        $ticketMedia = $budget->ticket->media->map(function ($media) {
            return [
                'id'          => $media->id,
                'file_name'   => $media->file_name,
                'mime_type'   => $media->mime_type,
                'url'         => $media->getUrl(),
                'created_at'  => $media->created_at?->toISOString(),
            ];
        })->values();

        return [
            'id'            => $budget->id,
            'status'        => $budget->ticket->status ?? 'N/A',
            'currency'      => $budget->currency,
            'exchange_rate' => $budget->exchange_rate,
            'description'   => $budget->description,
            'ticket'        => [
                'id'              => $budget->ticket->id ?? null,
                'folio'           => $budget->ticket->folio ?? 'N/A',
                'name'            => $budget->ticket->name ?? 'N/A',
                'report_number'   => $budget->ticket->report_number ?? null,
                'service_type'    => $budget->ticket->service_type ?? 'N/A',
                'scheduled_start' => $budget->ticket->scheduled_start ?? null,
                'scheduled_end'   => $budget->ticket->scheduled_end ?? null,
                'instructions'    => $budget->ticket->instructions ?? null,
                'customer'        => [
                    'id'   => $budget->ticket->customer->id ?? null,
                    'name' => $budget->ticket->customer->name ?? 'N/A',
                    'rfc'  => $budget->ticket->customer->rfc ?? 'N/A',
                ],
                'contact'         => [
                    'name'  => $budget->ticket->contact->name ?? 'N/A',
                    'phone' => $budget->ticket->contact->phone ?? 'N/A',
                    'email' => $budget->ticket->contact->email ?? 'N/A',
                ],
                'branch'          => [
                    'branch_name' => $budget->ticket->branch->branch_name ?? 'N/D',
                    'region'      => $budget->ticket->branch->region ?? 'N/D',
                    'country'     => $budget->ticket->branch->country ?? 'N/D',
                    'city'        => $budget->ticket->branch->city ?? 'N/D',
                    'unit'        => $budget->ticket->branch->unit ?? 'N/D',
                ],
                'seller'          => $budget->ticket->seller ? [
                    'name'  => $budget->ticket->seller->name,
                    'email' => $budget->ticket->seller->email,
                ] : null,
                'important_note'  => $budget->ticket->important_note ?? null,
                'technicians'     => $technicians,
                'technician_ids'  => array_map('intval', $budget->ticket->technicians ?? []),
                'assistant_technician_ids' => array_map('intval', $budget->ticket->assistant_technicians ?? []),
            ],
            'latest_catalog' => $budget->latestCatalog ? [
                'id'      => $budget->latestCatalog->id,
                'version' => $budget->latestCatalog->version,
                'subtotal' => $budget->latestCatalog->subtotal,
                'iva'      => $budget->latestCatalog->iva,
                'total'    => $budget->latestCatalog->total,
                'non_installation_labor' => $budget->latestCatalog->non_installation_labor,
                'labor_utility'         => $budget->latestCatalog->labor_utility,
                'customer_notes'        => $budget->latestCatalog->customer_notes,
                'status'   => $budget->latestCatalog->status,
                'status_label' => $budget->latestCatalog->statusLabel(),
                'is_approved' => $budget->latestCatalog->isApproved(),
                'approved_by_name' => $budget->latestCatalog->approver?->name ?? null,
                'items'    => $budget->latestCatalog->items->map(function ($item) {
                    return [
                        'id'          => $item->id,
                        'type'        => $item->type,
                        'description' => $item->description,
                        'unit'        => $item->unit,
                        'technician'  => $item->technician,
                        'hours'       => $item->hours,
                        'rate'        => $item->rate,
                        'quantity'    => $item->quantity,
                        'unit_price'  => $item->unit_price,
                        'total'       => $item->total,
                    ];
                }),
            ] : null,
            'catalogs'       => $budget->catalogs->map(function ($catalog) {
                return [
                    'id'      => $catalog->id,
                    'version' => $catalog->version,
                    'subtotal' => $catalog->subtotal,
                    'iva'      => $catalog->iva,
                    'total'    => $catalog->total,
                    'non_installation_labor' => $catalog->non_installation_labor,
                    'labor_utility'         => $catalog->labor_utility,
                    'customer_notes'        => $catalog->customer_notes,
                    'status'   => $catalog->status,
                    'status_label' => $catalog->statusLabel(),
                    'is_approved' => $catalog->isApproved(),
                    'approved_by_name' => $catalog->approver?->name ?? null,
                    'items'   => $catalog->items->map(function ($item) {
                        return [
                            'id'          => $item->id,
                            'type'        => $item->type,
                            'description' => $item->description,
                            'unit'        => $item->unit,
                            'technician'  => $item->technician,
                            'hours'       => $item->hours,
                            'rate'        => $item->rate,
                            'quantity'    => $item->quantity,
                            'unit_price'  => $item->unit_price,
                            'total'       => $item->total,
                        ];
                    }),
                ];
            }),
            'concepts'       => $budget->concepts->map(function ($concept) {
                return [
                    'id'      => $concept->id,
                    'concept' => $concept->concept,
                    'amount'  => $concept->amount,
                    'type'    => $concept->type,
                ];
            }),
            'survey_images'  => $budget->getMedia('survey_images')->map(function ($media) {
                return [
                    'id'   => $media->id,
                    'name' => $media->file_name,
                    'url'  => $media->getUrl(),
                ];
            }),
            'budget_files'   => $budget->getMedia('budget_files')->map(function ($media) {
                return [
                    'id'        => $media->id,
                    'file_name' => $media->file_name,
                    'mime_type' => $media->mime_type,
                    'size'      => $media->size,
                    'url'       => $media->getUrl(),
                ];
            }),
            'task_evidence'  => $taskEvidence,
            'ticket_media'   => $ticketMedia,
            'subtotal'       => $budget->total_cost,
        ];
    }
}