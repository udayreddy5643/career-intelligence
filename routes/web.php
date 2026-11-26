<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Web\CiaController;

/*
|--------------------------------------------------------------------------
| Web Routes — Cynaris Career Intelligence CIA Mode
|--------------------------------------------------------------------------
|
| Here is where you can register web routes for your application. These
| routes are loaded by the RouteServiceProvider within a group which
| contains the "web" middleware group.
|
*/

Route::get('/', function () {
    return redirect()->route('candidate.cia');
});

Route::prefix('candidate')->name('candidate.')->group(function () {
    // Main Career Intelligence CIA Interactive Workspace
    Route::get('/cia', [CiaController::class, 'index'])->name('cia');

    // Week 7 Day 2: Module 1 Skill Gap Analysis (LlamaIndex + Groq Pipeline)
    Route::post('/cia/career/skill-gap', [CiaController::class, 'careerSkillGap'])->name('cia.career.skill-gap');

    // Week 7 Day 3: Module 2 Career Recommendation Engine (CrewAI Agent)
    Route::post('/cia/career/recommend', [CiaController::class, 'recommendCareer'])->name('cia.career.recommend');

    // Week 7 Day 4: Module 3 Internship Matching (ChromaDB Vector Search)
    Route::post('/cia/career/match-internships', [CiaController::class, 'matchInternships'])->name('cia.career.match-internships');

    // Week 7 Day 5: Module 4 Learning Path Generator (LangGraph Workflow)
    Route::post('/cia/career/learning-path', [CiaController::class, 'learningPath'])->name('cia.career.learning-path');

    // Week 8 Day 1: Module 5 Resume Intelligence (Docling + Groq ATS Scoring)
    Route::post('/cia/career/resume-summary', [CiaController::class, 'resumeSummary'])->name('cia.career.resume-summary');

    // Week 8 Day 2: Module 6 & 7 Placement & Interview Readiness Scores (Student + Admin + CSV)
    Route::post('/cia/career/readiness', [CiaController::class, 'readinessScore'])->name('cia.career.readiness');
    Route::get('/cia/readiness/roster', [CiaController::class, 'readinessRoster'])->name('cia.readiness.roster');
    Route::get('/cia/readiness/export-csv', [CiaController::class, 'exportReadinessCsv'])->name('cia.readiness.export-csv');

    // Week 8 Day 3: Career Intelligence Report (Archetype Map + Employability Score + PDF)
    Route::post('/cia/career/report', [CiaController::class, 'careerReport'])->name('cia.career.report');
    Route::get('/cia/career/report/pdf', [CiaController::class, 'exportCareerReportPdf'])->name('cia.career.report.pdf');

    // Week 8 Day 4: CIA Memory Layer — ChromaDB Persistent Intern Profile
    Route::post('/cia/memory/upsert', [CiaController::class, 'memoryUpsert'])->name('cia.memory.upsert');
    Route::post('/cia/memory/query', [CiaController::class, 'memoryQuery'])->name('cia.memory.query');
    Route::get('/cia/memory/profile', [CiaController::class, 'memoryProfile'])->name('cia.memory.profile');
});

/*
|--------------------------------------------------------------------------
| API Contracts — Career Intelligence CIA Endpoints
|--------------------------------------------------------------------------
*/
Route::prefix('api/cia')->name('api.cia.')->group(function () {
    // Prompt routing through dual-LLM resilience pipeline (Groq -> OpenRouter -> Local KB)
    Route::post('/chat', [CiaController::class, 'chat'])->name('chat');
    
    // System health, provider operational states & telemetry
    Route::get('/status', [CiaController::class, 'status'])->name('status');
    
    // Candidate skill gap computation algorithm (supports both standard and RAG endpoints)
    Route::post('/skill-gap', [CiaController::class, 'careerSkillGap'])->name('skill-gap');

    // CrewAI Career Recommendations Endpoint
    Route::post('/recommend', [CiaController::class, 'recommendCareer'])->name('recommend');

    // ChromaDB Internship Vector Search Matching Endpoint
    Route::post('/match-internships', [CiaController::class, 'matchInternships'])->name('match-internships');

    // LangGraph 8-Week Learning Path Generator Endpoint
    Route::post('/learning-path', [CiaController::class, 'learningPath'])->name('learning-path');

    // Docling + Groq ATS Resume Summary Endpoint
    Route::post('/resume-summary', [CiaController::class, 'resumeSummary'])->name('resume-summary');

    // Placement & Interview Readiness Endpoints
    Route::post('/readiness', [CiaController::class, 'readinessScore'])->name('readiness');
    Route::get('/readiness/roster', [CiaController::class, 'readinessRoster'])->name('readiness.roster');
    Route::get('/readiness/export-csv', [CiaController::class, 'exportReadinessCsv'])->name('readiness.export-csv');

    // Career Intelligence Report & PDF Export Endpoints
    Route::post('/report', [CiaController::class, 'careerReport'])->name('report');
    Route::get('/report/pdf', [CiaController::class, 'exportCareerReportPdf'])->name('report.pdf');

    // ChromaDB Persistent Intern Memory Layer Endpoints
    Route::post('/memory/upsert', [CiaController::class, 'memoryUpsert'])->name('memory.upsert');
    Route::post('/memory/query', [CiaController::class, 'memoryQuery'])->name('memory.query');
    Route::get('/memory/profile', [CiaController::class, 'memoryProfile'])->name('memory.profile');
});
