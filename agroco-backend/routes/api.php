<?php

use App\Http\Controllers\AdminController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\ChatbotController;
use App\Http\Controllers\FertilizerPlanController;
use App\Http\Controllers\LotController;
use App\Http\Controllers\MarketController;
use App\Http\Controllers\RecommendationController;
use App\Http\Controllers\SoilAnalysisController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function () {

    // ========= RUTAS PÚBLICAS =========
    Route::post('/register', [AuthController::class, 'register']);
    Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:5,1');
    // Avatar público (para <img src=...>)
    Route::get('/avatar/{user}', [AuthController::class, 'avatar']);

    // Tabla de requerimientos de arroz (para el frontend)
    Route::get('/rice/requirements', [RecommendationController::class, 'riceRequirements']);

    // ========= LINK FIRMADO (descarga directa con token rotatorio) =========
    Route::get('/fert-plans/{plan}/download/{token}', [FertilizerPlanController::class, 'download'])
        ->middleware('signed')
        ->name('fert-plans.download');

    // ========= RUTAS PROTEGIDAS =========
    Route::middleware(['auth:sanctum', 'tenant'])->group(function () {

        // --- Sesión / Perfil ---
        Route::post('/logout', [AuthController::class, 'logout']);
        Route::get('/me', [AuthController::class, 'me']);
        Route::post('/password/change', [AuthController::class, 'changePassword']);
        Route::put('/profile', [AuthController::class, 'updateProfile']);
        Route::post('/profile/photo', [AuthController::class, 'updatePhoto']);

        // --- Lotes ---
        Route::get('/lots', [LotController::class, 'index']);
        Route::post('/lots', [LotController::class, 'store']);
        Route::get('/lots/{lot}', [LotController::class, 'show']);
        Route::put('/lots/{lot}', [LotController::class, 'update']);
        Route::delete('/lots/{lot}', [LotController::class, 'destroy']);

        // --- Análisis de suelo (manual) ---
        Route::get('/soil-analyses', [SoilAnalysisController::class, 'index']);
        Route::post('/lots/{lot}/soil-analyses', [SoilAnalysisController::class, 'store']);
        Route::get('/soil-analyses/{soilAnalysis}', [SoilAnalysisController::class, 'show'])->name('soil-analyses.show');
        Route::put('/soil-analyses/{soilAnalysis}', [SoilAnalysisController::class, 'update']);
        Route::delete('/soil-analyses/{soilAnalysis}', [SoilAnalysisController::class, 'destroy']);

        // --- Plan de fertilización ---
        // Genera el plan, guarda el PDF y retorna un link de descarga directa (firmado)
        Route::post('/soil-analyses/{soilAnalysis}/plan/generate', [FertilizerPlanController::class, 'generate']);
        Route::post('/assistant/chat', [ChatbotController::class, 'respond'])->middleware('throttle:assistant');

        // --- Mercado: Precio del arroz (COP/tonelada)
        // Precio del arroz: solo datos reales, con fuente y fecha
        Route::get('/market/rice', [MarketController::class, 'rice']);
        Route::get('/market/rice/history', [MarketController::class, 'riceHistory']);

        // ========= ADMIN =========
        // Operador de plataforma: ve todas las empresas (bypass explícito, después de verificar admin).
        Route::middleware(['admin', 'tenancy.bypass'])->prefix('admin')->group(function () {
            Route::get('/summary', [AdminController::class, 'summary']);

            Route::get('/users', [AdminController::class, 'users']);
            Route::post('/users', [AdminController::class, 'storeUser']);
            Route::put('/users/{user}', [AdminController::class, 'updateUser']);
            Route::delete('/users/{user}', [AdminController::class, 'destroyUser']);

            Route::get('/soil-analyses', [AdminController::class, 'soilAnalyses']);
            Route::get('/fertilizer-plans', [AdminController::class, 'fertilizerPlans']);
        });
    });

    // Respuesta a preflight CORS (OPTIONS) para cualquier ruta de v1
    Route::options('/{any}', function () {
        return response()->noContent();
    })->where('any', '.*');
});
