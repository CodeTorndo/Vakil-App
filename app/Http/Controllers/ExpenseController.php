<?php

namespace App\Http\Controllers;

use App\Models\Expense;
use App\Models\ExpenseCategory;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;

class ExpenseController extends BaseController
{
    public function index(Request $request)
    {
        if (!Auth::user()->can('manage-expenses')) {
            return redirect()->back()->with('error', __('Permission Denied.'));
        }

 $query = Expense::with(['category', 'creator', 'case'])->where(function ($q) {
            if (Auth::user()->can('manage-any-expenses')) {
                $q->whereIn('created_by', getCompanyAndUsersId());
            } elseif (Auth::user()->can('manage-own-expenses')) {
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
        if ($request->search) {
            $query->where(function ($q) use ($request) {
                $searchTerm = $request->search;

                $q->where('description', 'like', '%' . $searchTerm . '%')
                    ->orWhereHas('category', function ($categoryQuery) use ($searchTerm) {
                        $categoryQuery->where('name', 'like', '%' . $searchTerm . '%');
                    })
                    ->orWhereHas('case', function ($caseQuery) use ($searchTerm) {
                        $caseQuery->where('case_id', 'like', '%' . $searchTerm . '%')
                                  ->orWhere('title', 'like', '%' . $searchTerm . '%')
                                  // Handle full case display format like "CASE000005 - Family Law Matter #5"
                                  ->orWhereRaw("CONCAT(case_id, ' - ', title) LIKE ?", ['%' . $searchTerm . '%']);
                    })
                    // Add date-based search
                    ->orWhere('expense_date', 'like', '%' . $searchTerm . '%')
                    // Handle different date formats
                    ->orWhereRaw("DATE_FORMAT(expense_date, '%Y-%m-%d') LIKE ?", ['%' . $searchTerm . '%'])
                    ->orWhereRaw("DATE_FORMAT(expense_date, '%d/%m/%Y') LIKE ?", ['%' . $searchTerm . '%'])
                    ->orWhereRaw("DATE_FORMAT(expense_date, '%m/%d/%Y') LIKE ?", ['%' . $searchTerm . '%'])
                    ->orWhereRaw("DATE_FORMAT(expense_date, '%d-%m-%Y') LIKE ?", ['%' . $searchTerm . '%']);
            });
        }

        if ($request->expense_category_id && $request->expense_category_id !== 'all') {
            $query->where('expense_category_id', $request->expense_category_id);
        }

        if ($request->is_billable !== null && $request->is_billable !== 'all') {
            $query->where('is_billable', $request->is_billable);
        }

        if ($request->is_approved !== null && $request->is_approved !== 'all') {
            $query->where('is_approved', $request->is_approved);
        }

        // Handle sorting
        $sortField = $request->sort_field ?: 'expense_date';
        $sortDirection = $request->sort_direction ?: 'desc';

        // Validate sort field to prevent SQL injection
        $allowedSortFields = ['expense_date', 'amount', 'description', 'is_billable', 'is_approved'];
        if (!in_array($sortField, $allowedSortFields)) {
            $sortField = 'expense_date';
        }

        $query->orderBy($sortField, $sortDirection);

        // Handle pagination
        $perPage = $request->per_page ?: 10;
        $perPage = in_array($perPage, [10, 25, 50, 100]) ? $perPage : 10;

        $expenses = $query->paginate($perPage);

        $categories = ExpenseCategory::where(function ($q) {
            if (Auth::user()->can('manage-any-expense-categories')) {
                $q->whereIn('created_by', getCompanyAndUsersId());
            } elseif (Auth::user()->can('manage-own-expense-categories')) {
                $q->where('created_by', Auth::id());
            } else {
                $q->whereRaw('1 = 0');
            }
        })->where('status', 'active')->select('id', 'name')->get();

        $cases = \App\Models\CaseModel::where(function ($q) {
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
            }
        })->select('id', 'case_id', 'title')->get();
        return Inertia::render('billing/expenses/index', [
            'expenses' => $expenses,
            'categories' => $categories,
            'cases' => $cases,
            'filters' => $request->only(['search', 'expense_category_id', 'is_billable', 'is_approved', 'sort_field', 'sort_direction', 'per_page']),
        ]);
    }

    public function store(Request $request)
    {
        if (!Auth::user()->can('create-expenses')) {
            return redirect()->back()->with('error', __('Permission Denied.'));
        }

        $request->validate([
            'case_id' => 'required|exists:cases,id',
            'expense_category_id' => 'required|exists:expense_categories,id',
            'description' => 'required|string|max:255',
            'amount' => 'required|numeric|min:0',
            'expense_date' => 'required|date',
            'is_billable' => 'boolean',
            'notes' => 'nullable|string|max:1000',
        ]);

        // Check for duplicate expense
        $duplicateExists = Expense::where('created_by', Auth::id())
            ->where('case_id', $request->case_id)
            ->where('expense_category_id', $request->expense_category_id)
            ->where('description', $request->description)
            ->where('amount', $request->amount)
            ->where('expense_date', $request->expense_date)
            ->exists();

        if ($duplicateExists) {
            return redirect()->back()->with('error', 'A similar expense entry already exists with the same details.');
        }

        if ($request->case_id) {
            $caseExists = \App\Models\CaseModel::where('id', $request->case_id)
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
                })->exists();

            if (!$caseExists) {
                return redirect()->back()->with('error', 'Invalid case selected.');
            }
        }

        $categoryExists = ExpenseCategory::where('id', $request->expense_category_id)
            ->where(function ($q) {
                if (Auth::user()->can('manage-any-expense-categories')) {
                    $q->whereIn('created_by', getCompanyAndUsersId());
                } elseif (Auth::user()->can('manage-own-expense-categories')) {
                    $q->where('created_by', Auth::id());
                } else {
                    $q->whereRaw('1 = 0');
                }
            })->exists();

        if (!$categoryExists) {
            return redirect()->back()->with('error', 'Invalid category selected.');
        }

        Expense::create([
            'created_by' => Auth::id(),
            'case_id' => $request->case_id,
            'expense_category_id' => $request->expense_category_id,
            'description' => $request->description,
            'amount' => $request->amount,
            'expense_date' => $request->expense_date,
            'is_billable' => $request->boolean('is_billable', true),
            'is_approved' => false,
            'notes' => $request->notes,
        ]);

        return redirect()->back()->with('success', 'Expense created successfully.');
    }

    public function update(Request $request, Expense $expense)
    {
        if (!Auth::user()->can('edit-expenses')) {
            return redirect()->back()->with('error', __('Permission Denied.'));
        }

        $hasAccess = false;
        if (Auth::user()->can('manage-any-expenses')) {
            $hasAccess = in_array($expense->created_by, getCompanyAndUsersId());
        } elseif (Auth::user()->can('manage-own-expenses')) {
            $hasAccess = $expense->created_by === Auth::id()
                || ($expense->case && $expense->case->client && $expense->case->client->user_id === Auth::id())
                || ($expense->case && $expense->case->teamMembers()->where('user_id', Auth::id())->exists());
        }

        if (!$hasAccess) {
            return redirect()->back()->with('error', 'Expense not found.');
        }

        $request->validate([
            'case_id' => 'required|exists:cases,id',
            'expense_category_id' => 'required|exists:expense_categories,id',
            'description' => 'required|string|max:255',
            'amount' => 'required|numeric|min:0',
            'expense_date' => 'required|date',
            'is_billable' => 'required|in:true,false,1,0',
            'notes' => 'nullable|string|max:1000',
        ]);

        if ($request->case_id) {
            $caseExists = \App\Models\CaseModel::where('id', $request->case_id)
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
                })->exists();

            if (!$caseExists) {
                return redirect()->back()->with('error', 'Invalid case selected.');
            }
        }

        $categoryExists = ExpenseCategory::where('id', $request->expense_category_id)
            ->where(function ($q) {
                if (Auth::user()->can('manage-any-expense-categories')) {
                    $q->whereIn('created_by', getCompanyAndUsersId());
                } elseif (Auth::user()->can('manage-own-expense-categories')) {
                    $q->where('created_by', Auth::id());
                } else {
                    $q->whereRaw('1 = 0');
                }
            })->exists();

        if (!$categoryExists) {
            return redirect()->back()->with('error', 'Invalid category selected.');
        }

        $expense->update([
            'case_id' => $request->case_id,
            'expense_category_id' => $request->expense_category_id,
            'description' => $request->description,
            'amount' => $request->amount,
            'expense_date' => $request->expense_date,
            'is_billable' => filter_var($request->is_billable, FILTER_VALIDATE_BOOLEAN),
            'notes' => $request->notes,
        ]);

        return redirect()->back()->with('success', 'Expense updated successfully.');
    }

    public function destroy(Expense $expense)
    {
        if (!Auth::user()->can('delete-expenses')) {
            return redirect()->back()->with('error', __('Permission Denied.'));
        }

        $hasAccess = false;
        if (Auth::user()->can('manage-any-expenses')) {
            $hasAccess = in_array($expense->created_by, getCompanyAndUsersId());
        } elseif (Auth::user()->can('manage-own-expenses')) {
            $hasAccess = $expense->created_by === Auth::id()
                || ($expense->case && $expense->case->client && $expense->case->client->user_id === Auth::id())
                || ($expense->case && $expense->case->teamMembers()->where('case_team_members.user_id', Auth::id())->exists());
        }

        if (!$hasAccess) {
            return redirect()->back()->with('error', 'Expense not found.');
        }

        $expense->delete();
        return redirect()->back()->with('success', 'Expense deleted successfully.');
    }

    public function approve(Expense $expense)
    {
        if (!Auth::user()->can('approve-expenses')) {
            return redirect()->back()->with('error', __('Permission Denied.'));
        }

        $hasAccess = false;
        if (Auth::user()->can('manage-any-expenses')) {
            $hasAccess = in_array($expense->created_by, getCompanyAndUsersId());
        } elseif (Auth::user()->can('manage-own-expenses')) {
            $hasAccess = $expense->created_by === Auth::id()
                || ($expense->case && $expense->case->client && $expense->case->client->user_id === Auth::id())
                || ($expense->case && $expense->case->teamMembers()->where('case_team_members.user_id', Auth::id())->exists());
        }

        if (!$hasAccess) {
            return redirect()->back()->with('error', 'Expense not found.');
        }

        $expense->update(['is_approved' => !$expense->is_approved]);
        return redirect()->back()->with('success', 'Expense approval status updated successfully.');
    }
}
