<?php

namespace Database\Seeders;

use App\Models\Document;
use App\Models\DocumentCategory;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class DocumentSeeder extends Seeder
{
    public function run(): void
    {
        $companyUsers = User::where('type', 'company')->get();
        
        foreach ($companyUsers as $companyUser) {
           $lindaDavis = User::where('email', 'linda.davis_' . $companyUser->id . '@example.com')->first();
            $categories = DocumentCategory::where('created_by', $companyUser->id)->get();
            
            if ($categories->count() > 0) {
                $demoImages = [
                    '/storage/media/a-advocate-saas-pic.png',
                    '/storage/media/b-advocate-saas-pic.png',
                    '/storage/media/c-advocate-saas-pic.png',
                    '/storage/media/d-advocate-saas-pic.png',
                    '/storage/media/e-advocate-saas-pic.png',
                    '/storage/media/f-advocate-saas-pic.png',
                    '/storage/media/g-advocate-saas-pic.png',
                    '/storage/media/h-advocate-saas-pic.png',
                    '/storage/media/i-advocate-saas-pic.png',
                    '/storage/media/j-advocate-saas-pic.png',
                    '/storage/media/k-advocate-saas-pic.png',
                    '/storage/media/client-advocate-saas-pic.png'
                ];
                
                // Linda Davis specific documents
                if ($lindaDavis) {
                    $lindaDocs = [
                        ['name' => 'Case Strategy Memorandum', 'description' => 'Comprehensive case strategy and litigation plan', 'status' => 'final', 'confidentiality' => 'confidential', 'tags' => ['strategy', 'litigation', 'memo']],
                        ['name' => 'Evidence Summary Report', 'description' => 'Detailed summary of all case evidence and exhibits', 'status' => 'final', 'confidentiality' => 'internal', 'tags' => ['evidence', 'summary', 'exhibits']],
                        ['name' => 'Witness Interview Notes', 'description' => 'Compiled notes from witness interviews and depositions', 'status' => 'review', 'confidentiality' => 'confidential', 'tags' => ['witness', 'interview', 'deposition']],
                        ['name' => 'Legal Research Brief', 'description' => 'Research brief on applicable case law and statutes', 'status' => 'final', 'confidentiality' => 'internal', 'tags' => ['research', 'brief', 'case-law']],
                    ];
                    
                    foreach ($lindaDocs as $docData) {
                        Document::firstOrCreate(['name' => $docData['name'], 'created_by' => $lindaDavis->id], [
                            'description' => $docData['description'],
                            'category_id' => $categories->random()->id,
                            'file_path' => $demoImages[array_rand($demoImages)],
                            'status' => $docData['status'],
                            'confidentiality' => $docData['confidentiality'],
                            'tags' => $docData['tags'],
                            'created_by' => $lindaDavis->id,
                        ]);
                    }
                }

                // Create 2-3 documents per company
                $documentCount = rand(8, 10);
                $documentNames = [
                    'Client Agreement Template',
                    'Legal Brief - Case Study',
                    'Evidence Documentation',
                    'Contract Review Document',
                    'Court Filing Motion',
                    'Research Memorandum',
                    'Settlement Agreement',
                    'Discovery Response'
                ];
                
                $descriptions = [
                    'Standard client service agreement template',
                    'Legal brief for ongoing case',
                    'Compiled evidence for case documentation',
                    'Contract review and analysis document',
                    'Court filing motion and supporting documents',
                    'Legal research memorandum',
                    'Settlement agreement documentation',
                    'Discovery response and exhibits'
                ];
                
                $statuses = ['draft', 'review', 'final', 'archived'];
                $confidentialities = ['public', 'internal', 'confidential', 'restricted'];
                
                for ($i = 1; $i <= $documentCount; $i++) {
                    $documentData = [
                        'name' => $documentNames[($companyUser->id + $i - 1) % count($documentNames)],
                        'description' => $descriptions[($companyUser->id + $i - 1) % count($descriptions)] . ' for ' . $companyUser->name . '.',
                        'category_id' => $categories->random()->id,
                        'file_path' => $demoImages[array_rand($demoImages)],
                        'status' => $statuses[rand(0, count($statuses) - 1)],
                        'confidentiality' => $confidentialities[rand(0, count($confidentialities) - 1)],
                        'tags' => ['document', 'legal', 'case_' . $i],
                        'created_by' => $companyUser->id,
                    ];
                    
                    $document = Document::firstOrCreate([
                        'name' => $documentData['name'],
                        'created_by' => $companyUser->id
                    ], $documentData);
                    
                    // Create document permissions for client users
                    $clientUsers = User::where('created_by', $companyUser->id)
                        ->where('type', 'client')
                        ->take(2) // Limit to 2 clients for performance
                        ->get();
                    
                    foreach ($clientUsers as $clientUser) {
                        \App\Models\DocumentPermission::firstOrCreate([
                            'document_id' => $document->id,
                            'user_id' => $clientUser->id
                        ], [
                            'permission_type' => 'view',
                            'expires_at' => null,
                            'created_by' => $companyUser->id
                        ]);
                    }
                }
            }
        }
    }
}