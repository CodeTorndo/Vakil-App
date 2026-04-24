<?php

namespace App\Http\Controllers;
use App\Models\Document;
use App\Models\DocumentCategory;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
use Illuminate\Support\Facades\Storage;

class DocumentController extends Controller
{
    public function index(Request $request)
    {
        if (!Auth::user()->can('manage-documents')) {
            return redirect()->back()->with('error', __('Permission Denied.'));
        }

        $query = Document::with(['category', 'creator'])->where(function ($q) {
            if (Auth::user()->can('manage-any-documents')) {
                $q->whereIn('created_by', getCompanyAndUsersId());
            } elseif (Auth::user()->can('manage-own-documents')) {
                $q->where('created_by', Auth::id());
            } else {
                $q->whereRaw('1 = 0');
            }
        });

        if ($request->has('search') && !empty($request->search)) {
            $query->where(function ($q) use ($request) {
                $q->where('name', 'like', '%' . $request->search . '%')
                    ->orWhere('description', 'like', '%' . $request->search . '%')
                    ->orWhereHas('category', function ($categoryQuery) use ($request) {
                        $categoryQuery->where('name', 'like', '%' . $request->search . '%');
                    });
            });
        }

        if ($request->has('category_id') && !empty($request->category_id) && $request->category_id !== 'all') {
            $query->where('category_id', $request->category_id);
        }

        if ($request->has('status') && !empty($request->status) && $request->status !== 'all') {
            $query->where('status', $request->status);
        }

        if ($request->has('confidentiality') && !empty($request->confidentiality) && $request->confidentiality !== 'all') {
            $query->where('confidentiality', $request->confidentiality);
        }

        // Handle sorting with validation
        $allowedSortFields = ['name', 'status', 'confidentiality', 'created_at', 'updated_at'];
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

        $documents = $query->paginate($perPage);

        $categories = DocumentCategory::where(function($q) {
            if (Auth::user()->can('manage-any-document-categories')) {
                $q->whereIn('created_by', getCompanyAndUsersId());
            } elseif (Auth::user()->can('manage-own-document-categories')) {
                $q->where('created_by', Auth::id());
            } else {
                $q->whereRaw('1 = 0');
            }
        })->where('status', 'active')->get(['id', 'name']);

        return Inertia::render('document-management/documents/index', [
            'documents' => $documents,
            'categories' => $categories,
            'filters' => $request->all(['search', 'category_id', 'status', 'confidentiality', 'sort_field', 'sort_direction', 'per_page']),
        ]);
    }

    public function show(Request $request, $documentId)
    {
        $document = Document::with(['category', 'creator'])
            ->where('id', $documentId)
            ->where(function ($q) {
                if (Auth::user()->can('manage-any-documents')) {
                    $q->whereIn('created_by', getCompanyAndUsersId());
                } elseif (Auth::user()->can('manage-own-documents')) {
                    $q->where('created_by', Auth::id());
                } else {
                    $q->whereRaw('1 = 0');
                }
            })->first();

        if (!$document) {
            return redirect()->route('document-management.documents.index')
                ->with('error', 'Document not found.');
        }

        $latestVersion = \App\Models\DocumentVersion::where('document_id', $documentId)
            ->orderBy('version_number', 'desc')
            ->first();

        // Get document comments (read-only)
        $comments = \App\Models\DocumentComment::with(['creator'])
            ->where('document_id', $documentId)
            ->where(function ($q) {
                if (Auth::user()->can('manage-any-document-comments')) {
                    $q->whereIn('created_by', getCompanyAndUsersId());
                } elseif (Auth::user()->can('manage-own-document-comments')) {
                    $q->where('created_by', Auth::id());
                } else {
                    $q->whereRaw('1 = 0');
                }
            })
            ->orderBy('created_at', 'desc')
            ->limit(10)
            ->get();

        // Get document permissions (read-only)
        $permissions = \App\Models\DocumentPermission::with(['user', 'creator'])
            ->where('document_id', $documentId)
            ->active()
            ->orderBy('created_at', 'desc')
            ->get();

        $comments->transform(function ($comment) {
            $data = $comment->toArray();

            $avatarPath = optional($comment->creator)->avatar;

            $data['creator']['avatar'] = check_file($avatarPath)
                ? get_file($avatarPath)
                : get_file('/storage/media/avatars/avatar.png');

            return $data;
        });

        return Inertia::render('document-management/documents/show', [
            'document' => $document,
            'latestVersion' => $latestVersion,
            'comments' => $comments,
            'permissions' => $permissions,
        ]);
    }

    public function store(Request $request)
    {
        if (!Auth::user()->can('create-documents')) {
            return redirect()->back()->with('error', __('Permission Denied.'));
        }
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'description' => 'nullable|string',
            'category_id' => 'required|exists:document_categories,id',
            'file' => 'required|string',
            'status' => 'nullable|in:draft,review,final,archived',
            'confidentiality' => 'nullable|in:public,internal,confidential,restricted',
            'tags' => 'nullable|array',
        ]);

        $categoryQuery = DocumentCategory::where('id', $validated['category_id'])->where('status', 'active');
        if (Auth::user()->can('manage-any-document-categories')) {
            $categoryQuery->whereIn('created_by', getCompanyAndUsersId());
        } elseif (Auth::user()->can('manage-own-document-categories')) {
            $categoryQuery->where('created_by', Auth::id());
        }
        $category = $categoryQuery->first();

        if (!$category) {
            return redirect()->back()->with('error', 'Invalid category selection.');
        }

        // Check if document with same name and category already exists for this company
        $exists = Document::where('name', $validated['name'])
            ->where('category_id', $validated['category_id'])
            ->whereIn('created_by', getCompanyAndUsersId())
            ->exists();

        if ($exists) {
            return redirect()->back()->with('error', 'A document with this name and category already exists.');
        }

        $validated['file_path'] = $validated['file'];
        if (!empty($validated['file_path'])) {
            $validated['file_path'] = convertToRelativePath($validated['file_path']);
        }
        $validated['created_by'] = Auth::id();
        $validated['status'] = $validated['status'] ?? 'draft';
        $validated['confidentiality'] = $validated['confidentiality'] ?? 'internal';
        unset($validated['file']);

        Document::create($validated);

        return redirect()->back()->with('success', 'Document uploaded successfully.');
    }

    public function update(Request $request, $documentId)
    {
        if (!Auth::user()->can('edit-documents')) {
            return redirect()->back()->with('error', __('Permission Denied.'));
        }

        $document = Document::where('id', $documentId)
            ->where(function ($q) {
                if (Auth::user()->can('manage-any-documents')) {
                    $q->whereIn('created_by', getCompanyAndUsersId());
                } elseif (Auth::user()->can('manage-own-documents')) {
                    $q->where('created_by', Auth::id());
                } else {
                    $q->whereRaw('1 = 0');
                }
            })->first();

        if (!$document) {
            return redirect()->back()->with('error', 'Document not found.');
        }

        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'description' => 'nullable|string',
            'category_id' => 'required|exists:document_categories,id',
            'status' => 'nullable|in:draft,review,final,archived',
            'confidentiality' => 'nullable|in:public,internal,confidential,restricted',
            'tags' => 'nullable|array',
        ]);

        $categoryQuery = DocumentCategory::where('id', $validated['category_id'])->where('status', 'active');
        if (Auth::user()->can('manage-any-document-categories')) {
            $categoryQuery->whereIn('created_by', getCompanyAndUsersId());
        } elseif (Auth::user()->can('manage-own-document-categories')) {
            $categoryQuery->where('created_by', Auth::id());
        }
        $category = $categoryQuery->first();

        if (!$category) {
            return redirect()->back()->with('error', 'Invalid category selection.');
        }

        // Check if document with same name and category already exists for this company (excluding current)
        $exists = Document::where('name', $validated['name'])
            ->where('category_id', $validated['category_id'])
            ->whereIn('created_by', getCompanyAndUsersId())
            ->where('id', '!=', $documentId)
            ->exists();

        if ($exists) {
            return redirect()->back()->with('error', 'A document with this name and category already exists.');
        }

        $document->update($validated);

        return redirect()->back()->with('success', 'Document updated successfully.');
    }

    public function destroy($documentId)
    {
        if (!Auth::user()->can('delete-documents')) {
            return redirect()->back()->with('error', __('Permission Denied.'));
        }

        $document = Document::where('id', $documentId)
            ->where(function ($q) {
                if (Auth::user()->can('manage-any-documents')) {
                    $q->whereIn('created_by', getCompanyAndUsersId());
                } elseif (Auth::user()->can('manage-own-documents')) {
                    $q->where('created_by', Auth::id());
                } else {
                    $q->whereRaw('1 = 0');
                }
            })->first();

        if (!$document) {
            return redirect()->back()->with('error', 'Document not found.');
        }

        // Delete file from storage
        if ($document->file_path && Storage::disk('public')->exists(str_replace('/storage/', '', $document->file_path))) {
            Storage::disk('public')->delete(str_replace('/storage/', '', $document->file_path));
        }

        $document->delete();

        return redirect()->back()->with('success', 'Document deleted successfully.');
    }

    public function toggleStatus(Request $request, $documentId)
    {
        if (!Auth::user()->can('toggle-status-documents')) {
            return redirect()->back()->with('error', __('Permission Denied.'));
        }

        $document = Document::where('id', $documentId)
            ->where(function ($q) {
                if (Auth::user()->can('manage-any-documents')) {
                    $q->whereIn('created_by', getCompanyAndUsersId());
                } elseif (Auth::user()->can('manage-own-documents')) {
                    $q->where('created_by', Auth::id());
                } else {
                    $q->whereRaw('1 = 0');
                }
            })->first();

        if (!$document) {
            return redirect()->back()->with('error', 'Document not found.');
        }

        $validated = $request->validate([
            'status' => 'required|in:draft,review,final,archived',
        ]);

        $document->update($validated);

        return redirect()->back()->with('success', 'Document status updated successfully.');
    }

    public function download($documentId)
    {
        if (!Auth::user()->can('download-documents')) {
            return redirect()->back()->with('error', __('Permission Denied.'));
        }

        $document = Document::where('id', $documentId)
            ->where(function ($q) {
                if (Auth::user()->can('manage-any-documents')) {
                    $q->whereIn('created_by', getCompanyAndUsersId());
                } elseif (Auth::user()->can('manage-own-documents')) {
                    $q->where('created_by', Auth::id());
                } else {
                    $q->whereRaw('1 = 0');
                }
            })->first();

        if (!$document || !$document->file_path) {
            return redirect()->back()->with('error', 'Document not found.');
        }

        $originalPath = $document->file_path;
        $originalFilename = basename($originalPath);

        // Handle full URLs (like DemoMedia files)
        if (str_starts_with($originalPath, 'http')) {
            $parsedUrl = parse_url($originalPath);
            if (isset($parsedUrl['path'])) {
                $publicPath = public_path(ltrim($parsedUrl['path'], '/'));
                if (file_exists($publicPath)) {
                    return response()->download($publicPath, $originalFilename);
                }
            }
        }

        // Handle /storage/ paths (Laravel storage)
        if (str_starts_with($originalPath, '/storage/')) {
            $storagePath = str_replace('/storage/', '', $originalPath);
            if (Storage::disk('public')->exists($storagePath)) {
                return response()->download(storage_path('app/public/' . $storagePath), $originalFilename);
            }
        }

        // Try as direct storage path
        if (Storage::disk('public')->exists($originalPath)) {
            return response()->download(storage_path('app/public/' . $originalPath), $originalFilename);
        }

        return redirect()->back()->with('error', 'File not found.');
    }

    public function apiDownload($documentId)
    {
        if (!Auth::user()->can('download-documents')) {
            return response()->json(['error' => 'Permission Denied'], 403);
        }

        $document = Document::where('id', $documentId)
            ->where(function ($q) {
                if (Auth::user()->can('manage-any-documents')) {
                    $q->whereIn('created_by', getCompanyAndUsersId());
                } elseif (Auth::user()->can('manage-own-documents')) {
                    $q->where('created_by', Auth::id());
                } else {
                    $q->whereRaw('1 = 0');
                }
            })->first();

        if (!$document || !$document->file_path) {
            return response()->json(['error' => 'Document not found'], 404);
        }

        $originalPath = $document->file_path;
        $originalFilename = basename($originalPath);

        // Handle full URLs (like DemoMedia files)
        if (str_starts_with($originalPath, 'http')) {
            $parsedUrl = parse_url($originalPath);
            if (isset($parsedUrl['path'])) {
                $publicPath = public_path(ltrim($parsedUrl['path'], '/'));
                if (file_exists($publicPath)) {
                    return response()->download($publicPath, $originalFilename);
                }
            }
        }

        // Handle /storage/ paths (Laravel storage)
        if (str_starts_with($originalPath, '/storage/')) {
            $storagePath = str_replace('/storage/', '', $originalPath);
            if (Storage::disk('public')->exists($storagePath)) {
                return response()->download(storage_path('app/public/' . $storagePath), $originalFilename);
            }
        }

        // Try as direct storage path
        if (Storage::disk('public')->exists($originalPath)) {
            return response()->download(storage_path('app/public/' . $originalPath), $originalFilename);
        }

        return response()->json(['error' => 'File not found'], 404);
    }
}
