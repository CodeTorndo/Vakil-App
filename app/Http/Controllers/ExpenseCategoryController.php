<?php

namespace App\Http\Controllers;

use App\Models\ExpenseCategory;
use Illuminate\Support\Facades\Auth;
use Illuminate\Http\Request;
use Inertia\Inertia;

class ExpenseCategoryController extends Controller
{
    public function index(Request $request)
    {
        if (!Auth::user()->can('manage-expense-categories')) {
            return redirect()->back()->with('error', __('Permission Denied.'));
        }

        $query = ExpenseCategory::with(['creator'])->where(function ($q) {
            if (Auth::user()->can('manage-any-expense-categories')) {
                $q->whereIn('created_by', getCompanyAndUsersId());
            } elseif (Auth::user()->can('manage-own-expense-categories')) {
                $q->where('created_by', Auth::id());
            } else {
                $q->whereRaw('1 = 0');
            }
        });

        if ($request->has('search') && !empty($request->search)) {
            $query->where(function ($q) use ($request) {
                $q->where('name', 'like', '%' . $request->search . '%')
                    ->orWhere('description', 'like', '%' . $request->search . '%');
            });
        }

        if ($request->has('status') && !empty($request->status) && $request->status !== 'all') {
            $query->where('status', $request->status);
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
        
        $expenseCategories = $query->paginate($perPage);

        return Inertia::render('billing/expense-categories/index', [
            'expenseCategories' => $expenseCategories,
            'filters' => $request->all(['search', 'status', 'sort_field', 'sort_direction', 'per_page']),
        ]);
    }

    public function store(Request $request)
    {
        if (!Auth::user()->can('create-expense-categories')) {
            return redirect()->back()->with('error', __('Permission Denied.'));
        }

        $validated = $request->validate([
            'name' => [
                'required',
                'string',
                'max:255',
                function ($attribute, $value, $fail) {
                    $exists = ExpenseCategory::whereRaw('LOWER(name) = ?', [strtolower($value)])
                        ->whereIn('created_by', getCompanyAndUsersId())
                        ->exists();
                    
                    if ($exists) {
                        $fail('An expense category with this name already exists.');
                    }
                }
            ],
            'description' => 'nullable|string',
            'status' => 'nullable|in:active,inactive',
        ]);

        $validated['created_by'] = Auth::id();
        $validated['status'] = $validated['status'] ?? 'active';

        ExpenseCategory::create($validated);

        return redirect()->back()->with('success', 'Expense category created successfully.');
    }

    public function update(Request $request, $expenseCategoryId)
    {
        if (!Auth::user()->can('edit-expense-categories')) {
            return redirect()->back()->with('error', __('Permission Denied.'));
        }

        $query = ExpenseCategory::where('id', $expenseCategoryId);

        if (Auth::user()->can('manage-any-expense-categories')) {
            $query->whereIn('created_by', getCompanyAndUsersId());
        } elseif (Auth::user()->can('manage-own-expense-categories')) {
            $query->where('created_by', Auth::id());
        } else {
            return redirect()->back()->with('error', __('Permission Denied.'));
        }

        $expenseCategory = $query->first();

        if (!$expenseCategory) {
            return redirect()->back()->with('error', 'Expense category not found.');
        }

        $validated = $request->validate([
            'name' => [
                'required',
                'string',
                'max:255',
                function ($attribute, $value, $fail) use ($expenseCategoryId) {
                    $exists = ExpenseCategory::whereRaw('LOWER(name) = ?', [strtolower($value)])
                        ->whereIn('created_by', getCompanyAndUsersId())
                        ->where('id', '!=', $expenseCategoryId)
                        ->exists();
                    
                    if ($exists) {
                        $fail('An expense category with this name already exists.');
                    }
                }
            ],
            'description' => 'nullable|string',
            'status' => 'nullable|in:active,inactive',
        ]);

        $expenseCategory->update($validated);

        return redirect()->back()->with('success', 'Expense category updated successfully.');
    }

    public function destroy($expenseCategoryId)
    {
        if (!Auth::user()->can('delete-expense-categories')) {
            return redirect()->back()->with('error', __('Permission Denied.'));
        }

        $query = ExpenseCategory::where('id', $expenseCategoryId);

        if (Auth::user()->can('manage-any-expense-categories')) {
            $query->whereIn('created_by', getCompanyAndUsersId());
        } elseif (Auth::user()->can('manage-own-expense-categories')) {
            $query->where('created_by', Auth::id());
        } else {
            return redirect()->back()->with('error', __('Permission Denied.'));
        }

        $expenseCategory = $query->first();

        if (!$expenseCategory) {
            return redirect()->back()->with('error', 'Expense category not found.');
        }

        $expenseCategory->delete();

        return redirect()->back()->with('success', 'Expense category deleted successfully.');
    }

    public function toggleStatus($expenseCategoryId)
    {
        if (!Auth::user()->can('toggle-status-expense-categories')) {
            return redirect()->back()->with('error', __('Permission Denied.'));
        }

        $query = ExpenseCategory::where('id', $expenseCategoryId);

        if (Auth::user()->can('manage-any-expense-categories')) {
            $query->whereIn('created_by', getCompanyAndUsersId());
        } elseif (Auth::user()->can('manage-own-expense-categories')) {
            $query->where('created_by', Auth::id());
        } else {
            return redirect()->back()->with('error', __('Permission Denied.'));
        }

        $expenseCategory = $query->first();

        if (!$expenseCategory) {
            return redirect()->back()->with('error', 'Expense category not found.');
        }

        $expenseCategory->status = $expenseCategory->status === 'active' ? 'inactive' : 'active';
        $expenseCategory->save();

        return redirect()->back()->with('success', 'Expense category status updated successfully.');
    }
}