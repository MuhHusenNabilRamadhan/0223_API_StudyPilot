<?php

use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\ContextualChatController;
use App\Http\Controllers\Api\V1\ConversationController;
use App\Http\Controllers\Api\V1\CourseController;
use App\Http\Controllers\Api\V1\DashboardController;
use App\Http\Controllers\Api\V1\EvaluationController;
use App\Http\Controllers\Api\V1\MaterialController;
use App\Http\Controllers\Api\V1\PracticeController;
use App\Http\Controllers\Api\V1\ProcessingController;
use App\Http\Controllers\Api\V1\ProfileController;
use App\Http\Controllers\Api\V1\QuizController;
use App\Http\Controllers\Api\V1\RuleBasedChatController;
use App\Http\Controllers\Api\V1\TopicController;
use Illuminate\Support\Facades\Route;

// File ini otomatis berprefix /api, sehingga URL akhir = /api/v1/...
// Parameter {id} selalu angka; controller mengambil data lewat scope kepemilikan (tanpa route-model binding).
Route::pattern('id', '[0-9]+');

Route::prefix('v1')->group(function () {

    // A. Autentikasi (tanpa token)
    Route::post('auth/register', [AuthController::class, 'register'])->middleware('throttle:20,1');
    Route::post('auth/login', [AuthController::class, 'login'])->middleware('throttle:10,1');

    // Semua endpoint di bawah wajib header: Authorization: Bearer {token}
    Route::middleware(['auth:sanctum', 'throttle:120,1'])->group(function () {

        // A. Akun
        Route::post('auth/logout', [AuthController::class, 'logout']);
        Route::get('profile', [ProfileController::class, 'show']);
        Route::put('profile', [ProfileController::class, 'update']);

        // B. Mata kuliah (CRUDS) — 'search' harus sebelum '{id}'
        Route::get('courses/search', [CourseController::class, 'search']);
        Route::get('courses', [CourseController::class, 'index']);
        Route::post('courses', [CourseController::class, 'store']);
        Route::get('courses/{id}', [CourseController::class, 'show']);
        Route::put('courses/{id}', [CourseController::class, 'update']);
        Route::delete('courses/{id}', [CourseController::class, 'destroy']);

        // C. Pertemuan/Topik (CRUDS)
        Route::get('topics', [TopicController::class, 'all']);
        Route::get('courses/{id}/topics/search', [TopicController::class, 'search']);
        Route::get('courses/{id}/topics', [TopicController::class, 'index']);
        Route::post('courses/{id}/topics', [TopicController::class, 'store']);
        Route::get('topics/{id}', [TopicController::class, 'show']);
        Route::put('topics/{id}', [TopicController::class, 'update']);
        Route::delete('topics/{id}', [TopicController::class, 'destroy']);

        // D. Materi (CRUDS + file)
        Route::get('materials', [MaterialController::class, 'all']);
        Route::get('topics/{id}/materials/search', [MaterialController::class, 'search']);
        Route::get('topics/{id}/materials', [MaterialController::class, 'index']);
        Route::post('topics/{id}/materials', [MaterialController::class, 'store']);
        Route::get('materials/{id}', [MaterialController::class, 'show']);
        Route::put('materials/{id}', [MaterialController::class, 'update']);
        Route::delete('materials/{id}', [MaterialController::class, 'destroy']);
        Route::get('materials/{id}/file', [MaterialController::class, 'file']);
        Route::post('materials/{id}/file', [MaterialController::class, 'replaceFile']);

        // F. Pemrosesan dokumen
        Route::get('materials/{id}/processing-status', [ProcessingController::class, 'status']);
        Route::post('materials/{id}/process', [ProcessingController::class, 'process']);

        // E. Dashboard, rekomendasi, progres, riwayat
        Route::get('dashboard', [DashboardController::class, 'index']);
        Route::get('recommendations', [DashboardController::class, 'recommendations']);
        Route::get('learning-progress', [DashboardController::class, 'progress']);
        Route::get('learning-history', [DashboardController::class, 'history']);
        Route::delete('conversations/{id}', [ConversationController::class, 'destroy']);

        // G. Rule-Based AI (tanpa Provider AI)
        Route::post('rule-based/chat', [RuleBasedChatController::class, 'chat']);
        Route::get('rule-based/conversations', [RuleBasedChatController::class, 'index']);
        Route::get('rule-based/conversations/{id}', [RuleBasedChatController::class, 'show']);

        // H. Contextual AI (RAG + Provider AI), dibatasi agar hemat kuota API
        Route::post('materials/{id}/contextual-chat', [ContextualChatController::class, 'chat'])
            ->middleware('throttle:30,1');
        Route::get('materials/{id}/conversations', [ContextualChatController::class, 'conversations']);

        // I. Practice
        Route::post('practice/generate', [PracticeController::class, 'generate'])->middleware('throttle:20,1');
        Route::post('practice/{id}/submit-answer', [PracticeController::class, 'submitAnswer']);
        Route::get('practice/{id}/result', [PracticeController::class, 'result']);

        // J. Quiz & evaluasi
        Route::post('quiz/generate', [QuizController::class, 'generate'])->middleware('throttle:20,1');
        Route::post('quiz/{id}/submit', [QuizController::class, 'submit']);
        Route::post('quiz/{id}/abort', [QuizController::class, 'abort']);
        Route::get('quiz/{id}/result', [QuizController::class, 'result']);
        Route::get('evaluations/{id}', [EvaluationController::class, 'show']);
    });
});
