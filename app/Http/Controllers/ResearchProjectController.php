<?php

namespace App\Http\Controllers;
use App\Models\ResearchProject;
use App\Models\ResearchType;
use App\Models\CaseModel;
use App\Models\ResearchSource;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;

class ResearchProjectController extends Controller
{
    public function index(Request $request)
    {
        if (!Auth::user()->can('manage-research-projects')) {
            return redirect()->back()->with('error', __('Permission Denied.'));
        }
        $query = ResearchProject::with(['case', 'creator', 'researchType'])->where(function ($q) {
            if (Auth::user()->can('manage-any-research-projects')) {
                $q->whereIn('created_by', getCompanyAndUsersId());
            } elseif (Auth::user()->can('manage-own-research-projects')) {
                $q->where('created_by', Auth::id())
                    ->orWhereHas('case.client', function ($cq) { 
                        $cq->where('user_id', Auth::id()); 
                    })
                    ->orWhereHas('case.teamMembers', function ($teamQuery) {
                        $teamQuery->where('user_id', Auth::id());
                    });
            } else {
                $q->whereRaw('1 = 0');
            }
        });

        if ($request->has('search') && !empty($request->search)) {
            $query->where(function ($q) use ($request) {
                $q->where('title', 'like', '%' . $request->search . '%')
                    ->orWhere('research_id', 'like', '%' . $request->search . '%')
                    ->orWhere('description', 'like', '%' . $request->search . '%')
                    ->orWhereHas('case', function ($caseQuery) use ($request) {
                        $caseQuery->where('case_id', 'like', '%' . $request->search . '%')
                                  ->orWhere('title', 'like', '%' . $request->search . '%');
                    })
                    ->orWhereHas('researchType', function ($typeQuery) use ($request) {
                        $typeQuery->where('name', 'like', '%' . $request->search . '%');
                    });
            });
        }

        if ($request->has('research_type_id') && $request->research_type_id !== 'all') {
            $query->where('research_type_id', $request->research_type_id);
        }

        if ($request->has('status') && $request->status !== 'all') {
            $query->where('status', $request->status);
        }

        if ($request->has('priority') && $request->priority !== 'all') {
            $query->where('priority', $request->priority);
        }

        if ($request->has('case_id') && $request->case_id !== 'all') {
            $query->where('case_id', $request->case_id);
        }

        // Handle sorting with validation


        $allowedSortFields = ['name', 'created_at', 'updated_at'];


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
        
        $projects = $query->paginate($perPage);

        $cases = CaseModel::where(function($q) {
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
        })->where('status', 'active')->get(['id', 'case_id', 'title']);
        
        $researchTypes = ResearchType::where(function($q) {
            if (Auth::user()->can('manage-any-research-types')) {
                $q->whereIn('created_by', getCompanyAndUsersId());
            } elseif (Auth::user()->can('manage-own-research-types')) {
                $q->where('created_by', Auth::id());
            } else {
                $q->whereRaw('1 = 0');
            }
        })->where('status', 'active')->get(['id', 'name']);

        return Inertia::render('legal-research/projects/index', [
            'projects' => $projects,
            'cases' => $cases,
            'researchTypes' => $researchTypes,
            'filters' => $request->all(['search', 'research_type_id', 'status', 'priority', 'case_id', 'sort_field', 'sort_direction', 'per_page']),
        ]);
    }

    public function store(Request $request)
    {
        if (!Auth::user()->can('create-research-projects')) {
            return redirect()->back()->with('error', __('Permission Denied.'));
        }
        $validated = $request->validate([
            'title' => 'required|string|max:255',
            'description' => 'nullable|string',
            'research_type_id' => 'required|exists:research_types,id',
            'case_id' => 'required|exists:cases,id',
            'priority' => 'required|in:low,medium,high,urgent',
            'due_date' => 'nullable|date|after:today',
            'status' => 'nullable|in:active,completed,on_hold,cancelled',
        ]);

        if ($validated['case_id']) {
            $case = CaseModel::where('id', $validated['case_id'])
                ->where(function ($q) {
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
                })->first();
            if (!$case) {
                return redirect()->back()->with('error', 'Invalid case selection.');
            }
        }

        $researchType = ResearchType::where('id', $validated['research_type_id'])
            ->where(function ($q) {
                if (Auth::user()->can('manage-any-research-types')) {
                    $q->whereIn('created_by', getCompanyAndUsersId());
                } elseif (Auth::user()->can('manage-own-research-types')) {
                    $q->where('created_by', Auth::id());
                } else {
                    $q->whereRaw('1 = 0');
                }
            })->first();
        if (!$researchType) {
            return redirect()->back()->with('error', 'Invalid research type selection.');
        }

        $validated['created_by'] = Auth::id();
        $validated['status'] = $validated['status'] ?? 'active';

        ResearchProject::create($validated);

        return redirect()->back()->with('success', 'Research project created successfully.');
    }

    public function update(Request $request, $projectId)
    {
        if (!Auth::user()->can('edit-research-projects')) {
            return redirect()->back()->with('error', __('Permission Denied.'));
        }
        $project = ResearchProject::where('id', $projectId)
            ->where(function ($q) {
                if (Auth::user()->can('manage-any-research-projects')) {
                    $q->whereIn('created_by', getCompanyAndUsersId());
                } elseif (Auth::user()->can('manage-own-research-projects')) {
                    $q->where('created_by', Auth::id())
                        ->orWhereHas('case.client', function ($cq) {
                            $cq->where('user_id', Auth::id());
                        })
                        ->orWhereHas('case.teamMembers', function ($teamQuery) {
                            $teamQuery->where('user_id', Auth::id());
                        });
                } else {
                    $q->whereRaw('1 = 0');
                }
            })->first();

        if (!$project) {
            return redirect()->back()->with('error', 'Research project not found.');
        }

        $validated = $request->validate([
            'title' => 'required|string|max:255',
            'description' => 'nullable|string',
            'research_type_id' => 'required|exists:research_types,id',
            'case_id' => 'nullable|exists:cases,id',
            'priority' => 'required|in:low,medium,high,urgent',
            'due_date' => 'nullable|date',
            'status' => 'nullable|in:active,completed,on_hold,cancelled',
        ]);

        if ($validated['case_id']) {
            $case = CaseModel::where('id', $validated['case_id'])
                ->where(function ($q) {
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
                })->first();
            if (!$case) {
                return redirect()->back()->with('error', 'Invalid case selection.');
            }
        }

        $researchType = ResearchType::where('id', $validated['research_type_id'])
            ->where(function ($q) {
                if (Auth::user()->can('manage-any-research-types')) {
                    $q->whereIn('created_by', getCompanyAndUsersId());
                } elseif (Auth::user()->can('manage-own-research-types')) {
                    $q->where('created_by', Auth::id());
                } else {
                    $q->whereRaw('1 = 0');
                }
            })->first();
        if (!$researchType) {
            return redirect()->back()->with('error', 'Invalid research type selection.');
        }

        $project->update($validated);

        return redirect()->back()->with('success', 'Research project updated successfully.');
    }

    public function destroy($projectId)
    {
        if (!Auth::user()->can('delete-research-projects')) {
            return redirect()->back()->with('error', __('Permission Denied.'));
        }
        $project = ResearchProject::where('id', $projectId)
            ->where(function ($q) {
                if (Auth::user()->can('manage-any-research-projects')) {
                    $q->whereIn('created_by', getCompanyAndUsersId());
                } elseif (Auth::user()->can('manage-own-research-projects')) {
                    $q->where('created_by', Auth::id())
                        ->orWhereHas('case.client', function ($cq) {
                            $cq->where('user_id', Auth::id());
                        })
                        ->orWhereHas('case.teamMembers', function ($teamQuery) {
                            $teamQuery->where('user_id', Auth::id());
                        });
                } else {
                    $q->whereRaw('1 = 0');
                }
            })->first();

        if (!$project) {
            return redirect()->back()->with('error', 'Research project not found.');
        }

        $project->delete();

        return redirect()->back()->with('success', 'Research project deleted successfully.');
    }

    public function toggleStatus(Request $request, $projectId)
    {
        if (!Auth::user()->can('toggle-status-research-projects')) {
            return redirect()->back()->with('error', __('Permission Denied.'));
        }
        $project = ResearchProject::where('id', $projectId)
            ->where(function ($q) {
                if (Auth::user()->can('manage-any-research-projects')) {
                    $q->whereIn('created_by', getCompanyAndUsersId());
                } elseif (Auth::user()->can('manage-own-research-projects')) {
                    $q->where('created_by', Auth::id())
                        ->orWhereHas('case.client', function ($cq) {
                            $cq->where('user_id', Auth::id());
                        })
                        ->orWhereHas('case.teamMembers', function ($teamQuery) {
                            $teamQuery->where('user_id', Auth::id());
                        });
                } else {
                    $q->whereRaw('1 = 0');
                }
            })->first();

        if (!$project) {
            return redirect()->back()->with('error', 'Research project not found.');
        }

        $validated = $request->validate([
            'status' => 'required|in:active,completed,on_hold,cancelled',
        ]);

        $project->update($validated);

        return redirect()->back()->with('success', 'Research project status updated successfully.');
    }

    public function show($projectId)
    {
        if (!Auth::user()->can('manage-research-projects')) {
            return redirect()->back()->with('error', __('Permission Denied.'));
        }
        $project = ResearchProject::with(['case', 'creator', 'researchType'])
            ->where('id', $projectId)
            ->where(function ($q) {
                if (Auth::user()->can('manage-any-research-projects')) {
                    $q->whereIn('created_by', getCompanyAndUsersId());
                } elseif (Auth::user()->can('manage-own-research-projects')) {
                    $q->where('created_by', Auth::id())
                        ->orWhereHas('case.client', function ($cq) {
                            $cq->where('user_id', Auth::id());
                        })
                        ->orWhereHas('case.teamMembers', function ($teamQuery) {
                            $teamQuery->where('user_id', Auth::id());
                        });
                } else {
                    $q->whereRaw('1 = 0');
                }
            })->first();

        if (!$project) {
            return redirect()->back()->with('error', 'Research project not found.');
        }

        $notes = $project->notes()
            ->where(function ($q) {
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
            })
            ->paginate(10, ['*'], 'notes_page');
        $citations = $project->citations()
            ->with('source')
            ->where(function ($q) {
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
            })
            ->paginate(10, ['*'], 'citations_page');
        
        $sources = ResearchSource::where(function($q) {
            if (Auth::user()->can('manage-any-research-sources')) {
                $q->whereIn('created_by', getCompanyAndUsersId());
            } elseif (Auth::user()->can('manage-own-research-sources')) {
                $q->where('created_by', Auth::id());
            } else {
                $q->whereRaw('1 = 0');
            }
        })->where('status', 'active')->get(['id', 'source_name']);

        return Inertia::render('legal-research/projects/view', [
            'project' => $project,
            'notes' => $notes,
            'citations' => $citations,
            'sources' => $sources,
        ]);
    }
}