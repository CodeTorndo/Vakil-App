<?php

namespace App\Http\Controllers;

use App\Events\NewCaseCreated;
use App\Models\CaseModel;
use App\Models\CaseType;
use App\Models\CaseStatus;
use App\Models\Client;
use App\Models\Court;
use App\Models\CaseTimeline;
use App\Models\CaseTeamMember;
use App\Models\CaseDocument;
use App\Models\DocumentType;
use App\Models\ResearchProject;
use App\Models\Task;
use App\Models\TaskType;
use App\Models\TaskStatus;
use App\Models\User;
use App\Models\Setting;
use App\Services\GoogleCalendarService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;

class CaseController extends BaseController
{
    public function index(Request $request)
    {
        if (Auth::user()->can('manage-cases')) {
            $query = CaseModel::with(['client', 'caseType', 'caseStatus', 'court', 'creator'])->where(function ($q) {
                if (Auth::user()->can('manage-any-cases')) {
                    $q->whereIn('created_by', getCompanyAndUsersId());
                } elseif (Auth::user()->can('manage-own-cases')) {
                     $q->where('created_by', Auth::id())
                        ->orWhereHas('client', function ($clientQuery) {
                            $clientQuery->where('user_id', Auth::id());
                        })
                        ->orWhereHas('teamMembers', function ($teamQuery) {
                            $teamQuery->where('user_id', Auth::id());
                        });
                } else {
                    $q->whereRaw('1 = 0');
                }
            });

            if ($request->has('search') && !empty($request->search)) {
                $query->where(function ($q) use ($request) {
                    $q->where('title', 'like', '%' . $request->search . '%')
                        ->orWhere('case_id', 'like', '%' . $request->search . '%')
                        ->orWhere('description', 'like', '%' . $request->search . '%')
                        ->orWhereHas('client', function ($clientQuery) use ($request) {
                            $clientQuery->where('name', 'like', '%' . $request->search . '%');
                        });
                });
            }

            if ($request->has('case_type_id') && !empty($request->case_type_id) && $request->case_type_id !== 'all') {
                $query->where('case_type_id', $request->case_type_id);
            }

            if ($request->has('case_status_id') && !empty($request->case_status_id) && $request->case_status_id !== 'all') {
                $query->where('case_status_id', $request->case_status_id);
            }

            if ($request->has('priority') && !empty($request->priority) && $request->priority !== 'all') {
                $query->where('priority', $request->priority);
            }

            if ($request->has('status') && !empty($request->status) && $request->status !== 'all') {
                $query->where('status', $request->status);
            }

            if ($request->has('court_id') && !empty($request->court_id) && $request->court_id !== 'all') {
                $query->where('court_id', $request->court_id);
            }

            // Handle sorting with validation
            $allowedSortFields = ['title', 'case_id', 'priority', 'status', 'filing_date', 'created_at', 'updated_at'];
            $sortField = $request->input('sort_field', 'created_at');
            $sortDirection = $request->input('sort_direction', 'desc');

            // Validate sort field
            if (!in_array($sortField, $allowedSortFields)) {
                $sortField = 'created_at';
            }

            // Validate sort direction
            $sortDirection = in_array($sortDirection, ['asc', 'desc']) ? $sortDirection : 'desc';

            $query->orderBy($sortField, $sortDirection);

            // Handle pagination with validation
            $perPage = $request->input('per_page', 10);
            if (!is_numeric($perPage) || $perPage < 1 || $perPage > 100) {
                $perPage = 10;
            }

            $cases = $query->paginate($perPage);

            $caseTypes = CaseType::where(function($q) {
                if (Auth::user()->can('manage-any-case-types')) {
                    $q->whereIn('created_by', getCompanyAndUsersId());
                } elseif (Auth::user()->can('manage-own-case-types')) {
                    $q->where('created_by', Auth::id());
                } else {
                    $q->whereRaw('1 = 0');
                }
            })->where('status', 'active')->get(['id', 'name']);

            $caseStatuses = CaseStatus::where(function($q) {
                if (Auth::user()->can('manage-any-case-statuses')) {
                    $q->whereIn('created_by', getCompanyAndUsersId());
                } elseif (Auth::user()->can('manage-own-case-statuses')) {
                    $q->where('created_by', Auth::id());
                } else {
                    $q->whereRaw('1 = 0');
                }
            })->where('status', 'active')->get(['id', 'name', 'is_default']);

            $clients = Client::where(function($q) {
                if (Auth::user()->can('manage-any-clients')) {
                    $q->whereIn('created_by', getCompanyAndUsersId());
                } elseif (Auth::user()->can('manage-own-clients')) {
                    $q->where('created_by', Auth::id())->orWhere('user_id', Auth::id());
                } else {
                    $q->whereRaw('1 = 0');
                }
            })->where('status', 'active')->get(['id', 'name']);

            $courts = Court::where(function($q) {
                if (Auth::user()->can('manage-any-courts')) {
                    $q->whereIn('created_by', getCompanyAndUsersId());
                } elseif (Auth::user()->can('manage-own-courts')) {
                    $q->where('created_by', Auth::id());
                } else {
                    $q->whereRaw('1 = 0');
                }
            })->where('status', 'active')->get(['id', 'name']);

            $googleCalendarEnabled = Setting::where('user_id', createdBy())
                ->where('key', 'googleCalendarEnabled')
                ->value('value') == '1';

            // Get plan limits for cases
            $authUser = auth()->user();
            $planLimits = null;
            if ($authUser->type === 'company' && $authUser->plan) {
                $currentCases = CaseModel::where('created_by', $authUser->id)->count();
                $planLimits = [
                    'current_cases' => $currentCases,
                    'max_cases' => $authUser->plan->max_cases,
                    'can_create' => $currentCases < $authUser->plan->max_cases && Auth::user()->can('create-cases')
                ];
            }
            elseif ($authUser->type !== 'superadmin' && $authUser->created_by) {
                $companyUser = User::find($authUser->created_by);
                if ($companyUser && $companyUser->type === 'company' && $companyUser->plan) {
                    $currentCases = CaseModel::where('created_by', $companyUser->id)->count();
                    $planLimits = [
                        'current_cases' => $currentCases,
                        'max_cases' => $companyUser->plan->max_cases,
                        'can_create' => $currentCases < $companyUser->plan->max_cases && Auth::user()->can('create-cases')
                    ];
                }
            }

            return Inertia::render('cases/index', [
                'cases' => $cases,
                'caseTypes' => $caseTypes,
                'caseStatuses' => $caseStatuses,
                'clients' => $clients,
                'courts' => $courts,
                'googleCalendarEnabled' => $googleCalendarEnabled,
                'planLimits' => $planLimits,
                'filters' => $request->all(['search', 'case_type_id', 'case_status_id', 'priority', 'status', 'court_id', 'sort_field', 'sort_direction', 'per_page']),
            ]);
        } else {
            return redirect()->back()->with('error', __('Permission Denied.'));
        }
    }

    public function show(Request $request, $caseId)
    {
        $case = CaseModel::with([
                'client',
                'caseType',
                'caseStatus',
                'court.judges' => function($query) {
                    $query->where('status', 'active');
                },
                'court.courtType'
            ])
            ->where('id', $caseId)
            ->where(function ($q) {
                if (Auth::user()->can('manage-any-cases')) {
                    $q->whereIn('created_by', getCompanyAndUsersId());
                } elseif (Auth::user()->can('manage-own-cases')) {
                    $q->where('created_by', Auth::id())
                        ->orWhereHas('client', function($clientQuery) {
                            $clientQuery->where('user_id', Auth::id());
                        })
                        ->orWhereHas('teamMembers', function ($teamQuery) {
                            $teamQuery->where('user_id', Auth::id());
                        });
                } else {
                    $q->whereRaw('1 = 0');
                }
            })->first();

        // Timeline query with filters
        $timelineQuery = CaseTimeline::with('event_type')->where('case_id', $caseId)->where(function ($q) {
            if (Auth::user()->can('manage-any-case-timelines')) {
                $q->whereIn('created_by', getCompanyAndUsersId());
            } elseif (Auth::user()->can('manage-own-case-timelines')) {
                $q->where('created_by', Auth::id());
            } else {
                $q->whereRaw('1 = 0');
            }
        });

        if ($request->has('timeline_search') && !empty($request->timeline_search)) {
            $timelineQuery->where(function ($q) use ($request) {
                $q->where('title', 'like', '%' . $request->timeline_search . '%')
                    ->orWhere('description', 'like', '%' . $request->timeline_search . '%');
            });
        }

        if ($request->has('timeline_event_type') && $request->timeline_event_type !== 'all') {
            $timelineQuery->where('event_type', $request->timeline_event_type);
        }

        if ($request->has('timeline_status') && $request->timeline_status !== 'all') {
            $timelineQuery->where('status', $request->timeline_status);
        }

        if ($request->has('timeline_completed') && $request->timeline_completed !== 'all') {
            $timelineQuery->where('is_completed', $request->timeline_completed === '1');
        }

        // Timeline sorting with validation
        $allowedTimelineSortFields = ['title', 'event_date', 'event_type', 'status', 'created_at'];
        $timelineSortField = $request->input('timeline_sort_field', 'event_date');
        $timelineSortDirection = $request->input('timeline_sort_direction', 'desc');

        if (!in_array($timelineSortField, $allowedTimelineSortFields)) {
            $timelineSortField = 'event_date';
        }
        $timelineSortDirection = in_array($timelineSortDirection, ['asc', 'desc']) ? $timelineSortDirection : 'desc';

        $timelineQuery->orderBy($timelineSortField, $timelineSortDirection);

        // Timeline pagination with validation
        $timelinePerPage = $request->input('timeline_per_page', 10);
        if (!is_numeric($timelinePerPage) || $timelinePerPage < 1 || $timelinePerPage > 100) {
            $timelinePerPage = 10;
        }

        $timelines = $timelineQuery->paginate($timelinePerPage, ['*'], 'timeline_page');

        // Team members query with filters
        $teamQuery = CaseTeamMember::with('user')
            ->where('case_id', $caseId)
            ->where(function ($q) {
                if (Auth::user()->can('manage-any-case-team-members')) {
                    $q->whereIn('created_by', getCompanyAndUsersId())
                        ->orWhereHas('case', function ($caseQuery) {
                            $caseQuery->whereIn('created_by', getCompanyAndUsersId());
                        });
                } elseif (Auth::user()->can('manage-own-case-team-members')) {
                    $q->where('created_by', Auth::id())
                        ->orWhereHas('case', function ($caseQuery) {
                            $caseQuery->where('created_by', Auth::id());
                        });
                } else {
                    $q->whereRaw('1 = 0');
                }
            });

        if ($request->has('team_search') && !empty($request->team_search)) {
            $teamQuery->whereHas('user', function ($q) use ($request) {
                $q->where('name', 'like', '%' . $request->team_search . '%');
            });
        }

        if ($request->has('team_role') && $request->team_role !== 'all') {
            $teamQuery->whereHas('user', function($q) use ($request) {
                $q->where('type', $request->team_role);
            });
        }

        if ($request->has('team_status') && $request->team_status !== 'all') {
            $teamQuery->where('status', $request->team_status);
        }

        // Team sorting with validation
        $allowedTeamSortFields = ['assigned_date', 'status', 'created_at'];
        $teamSortField = $request->input('team_sort_field', 'assigned_date');
        $teamSortDirection = $request->input('team_sort_direction', 'desc');

        if (!in_array($teamSortField, $allowedTeamSortFields)) {
            $teamSortField = 'assigned_date';
        }
        $teamSortDirection = in_array($teamSortDirection, ['asc', 'desc']) ? $teamSortDirection : 'desc';

        $teamQuery->orderBy($teamSortField, $teamSortDirection);

        // Team pagination with validation
        $teamPerPage = $request->input('team_per_page', 10);
        if (!is_numeric($teamPerPage) || $teamPerPage < 1 || $teamPerPage > 100) {
            $teamPerPage = 10;
        }

        $teamMembers = $teamQuery->paginate($teamPerPage, ['*'], 'team_page');

        // Case documents query with filters
        $documentsQuery = CaseDocument::where('case_id', $caseId)->where(function ($q) {
            if (Auth::user()->can('manage-any-case-documents')) {
                $q->whereIn('created_by', getCompanyAndUsersId());
            } elseif (Auth::user()->can('manage-own-case-documents')) {
                $q->where('created_by', Auth::id());
            } else {
                $q->whereRaw('1 = 0');
            }
        });

        if ($request->has('doc_search') && !empty($request->doc_search)) {
            $documentsQuery->where(function ($q) use ($request) {
                $q->where('document_name', 'like', '%' . $request->doc_search . '%')
                    ->orWhere('description', 'like', '%' . $request->doc_search . '%');
            });
        }

        if ($request->has('doc_type') && $request->doc_type !== 'all') {
            $documentsQuery->where('document_type', $request->doc_type);
        }

        if ($request->has('doc_confidentiality') && $request->doc_confidentiality !== 'all') {
            $documentsQuery->where('confidentiality', $request->doc_confidentiality);
        }

        if ($request->has('doc_status') && $request->doc_status !== 'all') {
            $documentsQuery->where('status', $request->doc_status);
        }

        // Documents sorting with validation
        $allowedDocSortFields = ['document_name', 'document_type', 'confidentiality', 'status', 'created_at'];
        $docSortField = $request->input('doc_sort_field', 'created_at');
        $docSortDirection = $request->input('doc_sort_direction', 'desc');

        if (!in_array($docSortField, $allowedDocSortFields)) {
            $docSortField = 'created_at';
        }
        $docSortDirection = in_array($docSortDirection, ['asc', 'desc']) ? $docSortDirection : 'desc';

        $documentsQuery->orderBy($docSortField, $docSortDirection);

        // Documents pagination with validation
        $docPerPage = $request->input('doc_per_page', 10);
        if (!is_numeric($docPerPage) || $docPerPage < 1 || $docPerPage > 100) {
            $docPerPage = 10;
        }

        $caseDocuments = $documentsQuery->paginate($docPerPage, ['*'], 'doc_page');

        $users = User::where('status', 'active')
            ->where(function ($q) {
                if (Auth::user()->can('manage-any-users')) {
                    $q->whereIn('created_by', getCompanyAndUsersId());
                } elseif (Auth::user()->can('manage-own-users')) {
                    $q->where('created_by', Auth::id())->orWhere('id', Auth::id());
                } else {
                    $q->whereRaw('1 = 0');
                }
            })
            ->whereDoesntHave('roles', function($q) {
                $q->where('name', 'client');
            })
            ->distinct()
            ->get(['id', 'name', 'email']);
        $documentTypes = DocumentType::where('status', 'active')
            ->where(function ($q) {
                if (Auth::user()->can('manage-any-document-types')) {
                    $q->whereIn('created_by', getCompanyAndUsersId());
                } elseif (Auth::user()->can('manage-own-document-types')) {
                    $q->where('created_by', Auth::id());
                } else {
                    $q->whereRaw('1 = 0');
                }
            })
            ->get(['id', 'name', 'color']);
        $roles = \Spatie\Permission\Models\Role::where('created_by', createdBy())
            ->where('name', '!=', 'superadmin')
            ->get(['id', 'name', 'label']);

        // Get case notes for this case
        $caseNotesQuery = \App\Models\CaseNote::with('creator')
            ->whereJsonContains('case_ids', (string)$caseId)
            ->where(function ($q) {
                if (Auth::user()->can('manage-any-case-notes')) {
                    $q->whereIn('created_by', getCompanyAndUsersId());
                } elseif (Auth::user()->can('manage-own-case-notes')) {
                    $q->where('created_by', Auth::id());
                } else {
                    $q->whereRaw('1 = 0');
                }
            })
            ->orderBy('created_at', 'desc');
        $caseNotes = $caseNotesQuery->paginate(10, ['*'], 'notes_page');

        // Get research projects for this case with their notes and citations
        $researchProjects = ResearchProject::with([
                'researchType',
                'notes' => function($query) {
                    $query->where(function ($q) {
                        if (Auth::user()->can('manage-any-research-notes')) {
                            $q->whereIn('created_by', getCompanyAndUsersId());
                        } elseif (Auth::user()->can('manage-own-research-notes')) {
                            $q->where('created_by', Auth::id())
                                ->orWhereHas('researchProject.case.client', function ($clientQuery) {
                                    $clientQuery->where('user_id', Auth::id());
                                });
                        } else {
                            $q->whereRaw('1 = 0');
                        }
                    });
                },
                'citations' => function($query) {
                    $query->where(function ($q) {
                        if (Auth::user()->can('manage-any-research-citations')) {
                            $q->whereIn('created_by', getCompanyAndUsersId());
                        } elseif (Auth::user()->can('manage-own-research-citations')) {
                            $q->where('created_by', Auth::id())
                                ->orWhereHas('researchProject.case.client', function ($clientQuery) {
                                    $clientQuery->where('user_id', Auth::id());
                                });
                        } else {
                            $q->whereRaw('1 = 0');
                        }
                    });
                },
                'citations.source'
            ])
            ->where('case_id', $caseId)
            ->where(function ($q) {
                if (Auth::user()->can('manage-any-research-projects')) {
                    $q->whereIn('created_by', getCompanyAndUsersId());
                } elseif (Auth::user()->can('manage-own-research-projects')) {
                    $q->where('created_by', Auth::id())
                        ->orWhereHas('case.client', function ($clientQuery) {
                            $clientQuery->where('user_id', Auth::id());
                        })
                        ->orWhereHas('case.teamMembers', function ($teamQuery) {
                            $teamQuery->where('user_id', Auth::id());
                        });
                } else {
                    $q->whereRaw('1 = 0');
                }
            })
            ->orderBy('created_at', 'desc')
            ->paginate(10, ['*'], 'research_page');

        // Tasks query with filters
        $tasksQuery = Task::with(['taskType', 'taskStatus', 'assignedUser'])
            ->where('case_id', $caseId)
            ->where(function ($q) {
                if (Auth::user()->can('manage-any-case-tasks')) {
                    $q->whereIn('created_by', getCompanyAndUsersId());
                } elseif (Auth::user()->can('manage-own-case-tasks')) {
                    $q->where('created_by', Auth::id());
                } else {
                    $q->whereRaw('1 = 0');
                }
            });

        if ($request->has('task_search') && !empty($request->task_search)) {
            $tasksQuery->where(function ($q) use ($request) {
                $q->where('title', 'like', '%' . $request->task_search . '%')
                    ->orWhere('description', 'like', '%' . $request->task_search . '%')
                    ->orWhere('task_id', 'like', '%' . $request->task_search . '%');
            });
        }

        if ($request->has('task_type_id') && $request->task_type_id !== 'all') {
            $tasksQuery->where('task_type_id', $request->task_type_id);
        }

        if ($request->has('task_status') && $request->task_status !== 'all') {
            $tasksQuery->where('status', $request->task_status);
        }

        if ($request->has('task_priority') && $request->task_priority !== 'all') {
            $tasksQuery->where('priority', $request->task_priority);
        }

        if ($request->has('task_assigned_to') && $request->task_assigned_to !== 'all') {
            $tasksQuery->where('assigned_to', $request->task_assigned_to);
        }

        // Tasks sorting with validation
        $allowedTaskSortFields = ['title', 'priority', 'status', 'due_date', 'created_at'];
        $taskSortField = $request->input('task_sort_field', 'due_date');
        $taskSortDirection = $request->input('task_sort_direction', 'asc');

        if (!in_array($taskSortField, $allowedTaskSortFields)) {
            $taskSortField = 'due_date';
        }
        $taskSortDirection = in_array($taskSortDirection, ['asc', 'desc']) ? $taskSortDirection : 'asc';

        $tasksQuery->orderBy($taskSortField, $taskSortDirection);

        // Tasks pagination with validation
        $taskPerPage = $request->input('task_per_page', 10);
        if (!is_numeric($taskPerPage) || $taskPerPage < 1 || $taskPerPage > 100) {
            $taskPerPage = 10;
        }

        $tasks = $tasksQuery->paginate($taskPerPage, ['*'], 'task_page');

        // Get task types and statuses for filters
        $taskTypes = TaskType::where('created_by', createdBy())
            ->where('status', 'active')
            ->get(['id', 'name']);
        $taskStatuses = TaskStatus::where('created_by', createdBy())
            ->where('status', 'active')
            ->get(['id', 'name']);
        $eventTypes = \App\Models\EventType::where('status', 'active')
            ->where(function ($q) {
                if (Auth::user()->can('manage-any-event-types')) {
                    $q->whereIn('created_by', getCompanyAndUsersId());
                } elseif (Auth::user()->can('manage-own-event-types')) {
                    $q->where('created_by', Auth::id());
                } else {
                    $q->whereRaw('1 = 0');
                }
            })
            ->get(['id', 'name']);

        $googleCalendarEnabled = Setting::where('user_id', createdBy())
            ->where('key', 'googleCalendarEnabled')
            ->value('value') == '1';

        return Inertia::render('cases/show', [
            'case' => $case,
            'timelines' => $timelines,
            'teamMembers' => $teamMembers,
            'caseDocuments' => $caseDocuments,
            'caseNotes' => $caseNotes,
            'researchProjects' => $researchProjects,
            'tasks' => $tasks,
            'users' => $users,
            'documentTypes' => $documentTypes,
            'roles' => $roles,
            'taskTypes' => $taskTypes,
            'taskStatuses' => $taskStatuses,
            'eventTypes' => $eventTypes,
            'googleCalendarEnabled' => $googleCalendarEnabled,
            'filters' => $request->all([
                'timeline_search', 'timeline_event_type', 'timeline_status', 'timeline_completed',
                'timeline_sort_field', 'timeline_sort_direction', 'timeline_per_page',
                'team_search', 'team_role', 'team_status',
                'team_sort_field', 'team_sort_direction', 'team_per_page',
                'doc_search', 'doc_type', 'doc_confidentiality', 'doc_status',
                'doc_sort_field', 'doc_sort_direction', 'doc_per_page',
                'task_search', 'task_type_id', 'task_status', 'task_priority', 'task_assigned_to',
                'task_sort_field', 'task_sort_direction', 'task_per_page'
            ]),
        ]);
    }

    public function create()
    {
        if (Auth::user()->can('create-cases')) {
            $clients = Client::where(function($q) {
                if (Auth::user()->can('manage-any-clients')) {
                    $q->whereIn('created_by', getCompanyAndUsersId());
                } elseif (Auth::user()->can('manage-own-clients')) {
                    $q->where('created_by', Auth::id())->orWhere('user_id', Auth::id());
                } else {
                    $q->whereRaw('1 = 0');
                }
            })
                ->where('status', 'active')
                ->get(['id', 'name']);

            $caseTypes = CaseType::where(function($q) {
                if (Auth::user()->can('manage-any-case-types')) {
                    $q->whereIn('created_by', getCompanyAndUsersId());
                } elseif (Auth::user()->can('manage-own-case-types')) {
                    $q->where('created_by', Auth::id());
                } else {
                    $q->whereRaw('1 = 0');
                }
            })
                ->where('status', 'active')
                ->get(['id', 'name']);

            $caseStatuses = CaseStatus::where(function($q) {
                if (Auth::user()->can('manage-any-case-statuses')) {
                    $q->whereIn('created_by', getCompanyAndUsersId());
                } elseif (Auth::user()->can('manage-own-case-statuses')) {
                    $q->where('created_by', Auth::id());
                } else {
                    $q->whereRaw('1 = 0');
                }
            })
                ->where('status', 'active')
                ->get(['id', 'name']);

            $courts = Court::where(function($q) {
                if (Auth::user()->can('manage-any-courts')) {
                    $q->whereIn('created_by', getCompanyAndUsersId());
                } elseif (Auth::user()->can('manage-own-courts')) {
                    $q->where('created_by', Auth::id());
                } else {
                    $q->whereRaw('1 = 0');
                }
            })
                ->where('status', 'active')
                ->get(['id', 'name']);

            return Inertia::render('cases/create', [
                'clients' => $clients,
                'caseTypes' => $caseTypes,
                'caseStatuses' => $caseStatuses,
                'courts' => $courts,
            ]);
        } else {
            return redirect()->back()->with('error', __('Permission Denied.'));
        }
    }

    public function store(Request $request)
    {
        if (Auth::user()->can('create-cases')) {
            // Check case limit
            $authUser = auth()->user();
            if ($authUser->type === 'company' && $authUser->plan) {
                $currentCases = CaseModel::where('created_by', $authUser->id)->count();
                $maxCases = $authUser->plan->max_cases;

                if ($currentCases >= $maxCases) {
                    return redirect()->back()->with('error', __('Case limit exceeded. Your plan allows maximum :max cases. Please upgrade your plan.', ['max' => $maxCases]));
                }
            }
            elseif ($authUser->type !== 'superadmin' && $authUser->created_by) {
                $companyUser = User::find($authUser->created_by);
                if ($companyUser && $companyUser->type === 'company' && $companyUser->plan) {
                    $currentCases = CaseModel::where('created_by', $companyUser->id)->count();
                    $maxCases = $companyUser->plan->max_cases;

                    if ($currentCases >= $maxCases) {
                        return redirect()->back()->with('error', __('Case limit exceeded. Your company plan allows maximum :max cases. Please contact your administrator.', ['max' => $maxCases]));
                    }
                }
            }

            $validated = $request->validate([
                'title' => 'required|string|max:255',
                'description' => 'nullable|string',
                'client_id' => 'required|exists:clients,id',
                'case_type_id' => 'required|exists:case_types,id',
                'case_status_id' => 'required|exists:case_statuses,id',
                'court_id' => 'required|exists:courts,id',
                'priority' => 'required|in:low,medium,high',
                'filing_date' => 'nullable|date',
                'expected_completion_date' => 'nullable|date',
                'estimated_value' => 'nullable|numeric|min:0',
                'opposing_party' => 'nullable|string',
                'court_details' => 'nullable|string',
                'status' => 'nullable|in:active,inactive',
                'sync_with_google_calendar' => 'nullable|boolean',
            ]);

            $validated['created_by'] = auth()->id();
            $validated['status'] = $validated['status'] ?? 'active';

            // Set default case status if not provided
            if (empty($validated['case_status_id'])) {
                $defaultStatus = CaseStatus::where('is_default', true)
                    ->where('status', 'active')
                    ->where(function($q) {
                        if (Auth::user()->can('manage-any-case-statuses')) {
                            $q->whereIn('created_by', getCompanyAndUsersId());
                        } elseif (Auth::user()->can('manage-own-case-statuses')) {
                            $q->where('created_by', Auth::id());
                        }
                    })
                    ->first();

                if ($defaultStatus) {
                    $validated['case_status_id'] = $defaultStatus->id;
                } else {
                    return redirect()->back()->with('error', 'No case status selected and no default status found. Please create a default case status first.');
                }
            }

            // Verify FK permissions and accessibility
            $clientQuery = Client::where('id', $validated['client_id'])->where('status', 'active');
            if (Auth::user()->can('manage-any-clients')) {
                $clientQuery->whereIn('created_by', getCompanyAndUsersId());
            } elseif (Auth::user()->can('manage-own-clients')) {
                $clientQuery->where('created_by', Auth::id());
            }
            $client = $clientQuery->first();

            $caseTypeQuery = CaseType::where('id', $validated['case_type_id'])->where('status', 'active');
            if (Auth::user()->can('manage-any-case-types')) {
                $caseTypeQuery->whereIn('created_by', getCompanyAndUsersId());
            } elseif (Auth::user()->can('manage-own-case-types')) {
                $caseTypeQuery->where('created_by', Auth::id());
            }
            $caseType = $caseTypeQuery->first();

            $caseStatusQuery = CaseStatus::where('id', $validated['case_status_id'])->where('status', 'active');
            if (Auth::user()->can('manage-any-case-statuses')) {
                $caseStatusQuery->whereIn('created_by', getCompanyAndUsersId());
            } elseif (Auth::user()->can('manage-own-case-statuses')) {
                $caseStatusQuery->where('created_by', Auth::id());
            }
            $caseStatus = $caseStatusQuery->first();

            $courtQuery = Court::where('id', $validated['court_id'])->where('status', 'active');
            if (Auth::user()->can('manage-any-courts')) {
                $courtQuery->whereIn('created_by', getCompanyAndUsersId());
            } elseif (Auth::user()->can('manage-own-courts')) {
                $courtQuery->where('created_by', Auth::id());
            }
            $court = $courtQuery->first();

            if (!$client || !$caseType || !$caseStatus || !$court) {
                return redirect()->back()->with('error', 'Invalid selection. Please try again.');
            }

            $case = CaseModel::create($validated);

            // Handle Google Calendar sync
            if ($case && $request->sync_with_google_calendar) {
                $calendarService = new GoogleCalendarService();
                $eventId = $calendarService->createEvent($case, createdBy(), 'case');
                if ($eventId) {
                    $case->update(['google_calendar_event_id' => $eventId]);
                }
            }

            // Trigger notifications
            if ($case && !IsDemo()) {
                event(new \App\Events\NewCaseCreated($case, $request->all()));
            }

            // Check for errors and combine them
            $emailError = session()->pull('email_error');
            $slackError = session()->pull('slack_error');
            $twilioError = session()->pull('twilio_error');

            $errors = [];
            if ($emailError) {
                $errors[] = __('Email send failed: ') . $emailError;
            }
            if ($slackError) {
                $errors[] = __('Slack send failed: ') . $slackError;
            }
            if ($twilioError) {
                $errors[] = __('SMS send failed: ') . $twilioError;
            }

            if (!empty($errors)) {
                $message = __('Case created successfully, but ') . implode(', ', $errors);
                return redirect()->back()->with('warning', $message);
            }

            return redirect()->back()->with('success', 'Case created successfully.');
        } else {
            return redirect()->back()->with('error', __('Permission Denied.'));
        }
    }

    public function update(Request $request, $caseId)
    {
        if (Auth::user()->can('edit-cases')) {
            $case = CaseModel::where('id', $caseId)->whereIn('created_by', getCompanyAndUsersId())->first();

            if (!$case) {
                return redirect()->back()->with('error', __('Case not found or access denied.'));
            }

            $validated = $request->validate([
                'title' => 'required|string|max:255',
                'description' => 'nullable|string',
                'client_id' => 'required|exists:clients,id',
                'case_type_id' => 'required|exists:case_types,id',
                'case_status_id' => 'required|exists:case_statuses,id',
                'court_id' => 'required|exists:courts,id',
                'priority' => 'required|in:low,medium,high',
                'filing_date' => 'nullable|date',
                'expected_completion_date' => 'nullable|date',
                'estimated_value' => 'nullable|numeric|min:0',
                'opposing_party' => 'nullable|string',
                'court_details' => 'nullable|string',
                'status' => 'nullable|in:active,inactive',
            ]);

            // Verify FK permissions and accessibility
            $clientQuery = Client::where('id', $validated['client_id'])->where('status', 'active');
            if (Auth::user()->can('manage-any-clients')) {
                $clientQuery->whereIn('created_by', getCompanyAndUsersId());
            } elseif (Auth::user()->can('manage-own-clients')) {
                $clientQuery->where('created_by', Auth::id());
            }
            $client = $clientQuery->first();

            $caseTypeQuery = CaseType::where('id', $validated['case_type_id'])->where('status', 'active');
            if (Auth::user()->can('manage-any-case-types')) {
                $caseTypeQuery->whereIn('created_by', getCompanyAndUsersId());
            } elseif (Auth::user()->can('manage-own-case-types')) {
                $caseTypeQuery->where('created_by', Auth::id());
            }
            $caseType = $caseTypeQuery->first();

            $caseStatusQuery = CaseStatus::where('id', $validated['case_status_id'])->where('status', 'active');
            if (Auth::user()->can('manage-any-case-statuses')) {
                $caseStatusQuery->whereIn('created_by', getCompanyAndUsersId());
            } elseif (Auth::user()->can('manage-own-case-statuses')) {
                $caseStatusQuery->where('created_by', Auth::id());
            }
            $caseStatus = $caseStatusQuery->first();

            $courtQuery = Court::where('id', $validated['court_id'])->where('status', 'active');
            if (Auth::user()->can('manage-any-courts')) {
                $courtQuery->whereIn('created_by', getCompanyAndUsersId());
            } elseif (Auth::user()->can('manage-own-courts')) {
                $courtQuery->where('created_by', Auth::id());
            }
            $court = $courtQuery->first();

            if (!$client || !$caseType || !$caseStatus || !$court) {
                return redirect()->back()->with('error', 'Invalid selection. Please try again.');
            }

            $case->update($validated);

            return redirect()->back()->with('success', 'Case updated successfully.');
        } else {
            return redirect()->back()->with('error', __('Permission Denied.'));
        }
    }

    public function destroy($caseId)
    {
        if (Auth::user()->can('delete-cases')) {
            $case = CaseModel::where('id', $caseId)->whereIn('created_by', getCompanyAndUsersId())->first();

            if (!$case) {
                return redirect()->back()->with('error', __('Case not found or access denied.'));
            }

            $case->delete();

            return redirect()->back()->with('success', 'Case deleted successfully.');
        } else {
            return redirect()->back()->with('error', __('Permission Denied.'));
        }
    }

    public function toggleStatus($caseId)
    {
        if (Auth::user()->can('toggle-status-cases')) {
            $case = CaseModel::where('id', $caseId) ->whereIn('created_by', getCompanyAndUsersId())->first();

            if (!$case) {
                return redirect()->back()->with('error', __('Case not found or access denied.'));
            }

            $case->status = $case->status === 'active' ? 'inactive' : 'active';
            $case->save();

            return redirect()->back()->with('success', 'Case status updated successfully.');
        } else {
            return redirect()->back()->with('error', __('Permission Denied.'));
        }
    }
}
