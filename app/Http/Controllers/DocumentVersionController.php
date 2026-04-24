<?php

namespace App\Http\Controllers;
use App\Models\Document;
use App\Models\DocumentVersion;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\DB;

class DocumentVersionController extends Controller
{
    public function index(Request $request)
    {
        if (!Auth::user()->can('manage-document-versions')) {
            return redirect()->back()->with('error', __('Permission Denied.'));
        }
        $query = DocumentVersion::with(['document', 'creator'])->where(function ($q) {
            if (Auth::user()->can('manage-any-document-versions')) {
                $q->whereIn('created_by', getCompanyAndUsersId());
            } elseif (Auth::user()->can('manage-own-document-versions')) {
                $q->where('created_by', Auth::id());
            } else {
                $q->whereRaw('1 = 0');
            }
        });

        if ($request->has('document_id') && !empty($request->document_id)) {
            $query->where('document_id', $request->document_id);
        }

        if ($request->has('search') && !empty($request->search)) {
            $query->where(function ($q) use ($request) {
                $q->where('version_number', 'like', '%' . $request->search . '%')
                    ->orWhere('changes_description', 'like', '%' . $request->search . '%')
                    ->orWhereHas('document', function ($docQuery) use ($request) {
                        $docQuery->where('name', 'like', '%' . $request->search . '%');
                    })
                    ->orWhereHas('creator', function ($creatorQuery) use ($request) {
                        $creatorQuery->where('name', 'like', '%' . $request->search . '%');
                    });
            });
        }

        // Handle sorting
        $sortField = $request->sort_field ?: 'created_at';
        $sortDirection = $request->sort_direction ?: 'desc';

        // Validate sort field to prevent SQL injection
        $allowedSortFields = ['created_at', 'version_number', 'changes_description'];
        if (!in_array($sortField, $allowedSortFields)) {
            $sortField = 'created_at';
        }

        $query->orderBy($sortField, $sortDirection);
        // Handle pagination with validation
        $perPage = $request->input('per_page', 10);
        if (!is_numeric($perPage) || $perPage < 1 || $perPage > 100) {
            $perPage = 10;
        }

        $versions = $query->paginate($perPage);

        $documents = Document::where(function($q) {
            if (Auth::user()->can('manage-any-documents')) {
                $q->whereIn('created_by', getCompanyAndUsersId());
            } elseif (Auth::user()->can('manage-own-documents')) {
                $q->where('created_by', Auth::id());
            }
        })->get(['id', 'name']);

        return Inertia::render('document-management/versions/index', [
            'versions' => $versions,
            'documents' => $documents,
            'filters' => $request->all(['search', 'document_id', 'per_page', 'sort_field', 'sort_direction']),
        ]);
    }

    public function store(Request $request)
    {
        if (!Auth::user()->can('create-document-versions')) {
            return redirect()->back()->with('error', __('Permission Denied.'));
        }
        $validated = $request->validate([
            'document_id' => 'required|exists:documents,id',
            'file' => 'required|string',
            'changes_description' => 'nullable|string',
        ]);

        $documentQuery = Document::where('id', $validated['document_id']);
        if (Auth::user()->can('manage-any-documents')) {
            $documentQuery->whereIn('created_by', getCompanyAndUsersId());
        } elseif (Auth::user()->can('manage-own-documents')) {
            $documentQuery->where('created_by', Auth::id());
        }
        $document = $documentQuery->first();

        if (!$document) {
            return redirect()->back()->with('error', 'Document not found.');
        }

        // Convert file path to relative path
        $validated['file_path'] = $validated['file'];
        if (!empty($validated['file_path'])) {
            $validated['file_path'] = convertToRelativePath($validated['file_path']);
        }
        unset($validated['file']);

        DB::transaction(function () use ($validated, $document, $request) {
            // Mark current version as not current
            DocumentVersion::where('document_id', $document->id)
                ->update(['is_current' => false]);

            // Get next version number
            $lastVersion = DocumentVersion::where('document_id', $document->id)
                ->orderBy('version_number', 'desc')
                ->first();

            $versionParts = explode('.', $lastVersion ? $lastVersion->version_number : '0.0');
            $newVersion = $versionParts[0] . '.' . ((int)$versionParts[1] + 1);

            // Create new version
            DocumentVersion::create([
                'document_id' => $document->id,
                'version_number' => $newVersion,
                'file_path' => $validated['file_path'],
                'changes_description' => $validated['changes_description'] ?? null,
                'is_current' => true,
                'created_by' => Auth::id(),
            ]);

            // Update document with new version info
            $document->update([
                'file_path' => $validated['file_path'],
            ]);
        });

        return redirect()->back()->with('success', 'New version created successfully.');
    }

    public function destroy($versionId)
    {
        if (!Auth::user()->can('delete-document-versions')) {
            return redirect()->back()->with('error', __('Permission Denied.'));
        }
        $version = DocumentVersion::where('id', $versionId)
            ->where(function ($q) {
                if (Auth::user()->can('manage-any-document-versions')) {
                    $q->whereIn('created_by', getCompanyAndUsersId());
                } elseif (Auth::user()->can('manage-own-document-versions')) {
                    $q->where('created_by', Auth::id());
                } else {
                    $q->whereRaw('1 = 0');
                }
            })->first();

        if (!$version) {
            return redirect()->back()->with('error', 'Version not found.');
        }

        if ($version->is_current) {
            return redirect()->back()->with('error', 'Cannot delete current version.');
        }

        // Delete file from storage
        if ($version->file_path && Storage::disk('public')->exists(str_replace('/storage/', '', $version->file_path))) {
            Storage::disk('public')->delete(str_replace('/storage/', '', $version->file_path));
        }

        $version->delete();

        return redirect()->back()->with('success', 'Version deleted successfully.');
    }

    public function download($versionId)
    {
        if (!Auth::user()->can('download-document-versions')) {
            return redirect()->back()->with('error', __('Permission Denied.'));
        }
        $version = DocumentVersion::where('id', $versionId)
            ->where(function ($q) {
                if (Auth::user()->can('manage-any-document-versions')) {
                    $q->whereIn('created_by', getCompanyAndUsersId());
                } elseif (Auth::user()->can('manage-own-document-versions')) {
                    $q->where('created_by', Auth::id());
                } else {
                    $q->whereRaw('1 = 0');
                }
            })->first();

        if (!$version || !$version->file_path) {
            return redirect()->back()->with('error', 'Version not found.');
        }

        $originalPath = $version->file_path;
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

    public function restore($versionId)
    {
        if (!Auth::user()->can('restore-document-versions')) {
            return redirect()->back()->with('error', __('Permission Denied.'));
        }
        $version = DocumentVersion::where('id', $versionId)
            ->where(function ($q) {
                if (Auth::user()->can('manage-any-document-versions')) {
                    $q->whereIn('created_by', getCompanyAndUsersId());
                } elseif (Auth::user()->can('manage-own-document-versions')) {
                    $q->where('created_by', Auth::id());
                } else {
                    $q->whereRaw('1 = 0');
                }
            })->first();

        if (!$version) {
            return redirect()->back()->with('error', 'Version not found.');
        }

        DB::transaction(function () use ($version) {
            // Mark all versions as not current
            DocumentVersion::where('document_id', $version->document_id)
                ->update(['is_current' => false]);

            // Mark this version as current
            $version->update(['is_current' => true]);

            // Update document with this version's info
            $version->document->update([
                'file_path' => $version->file_path,
            ]);
        });

        return redirect()->back()->with('success', 'Version restored successfully.');
    }
}
