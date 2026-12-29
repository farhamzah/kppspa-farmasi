<?php

use App\Console\Commands\AcademicUnitCleanupCommand;
use App\Console\Commands\AssignmentCancelReconcileCommand;
use App\Console\Commands\AuditPkpaSupervisorContinuityCommand;
use App\Console\Commands\AuthBridgeCheckCommand;
use App\Console\Commands\AuthBridgeSmokeTestCommand;
use App\Console\Commands\AuthModeCommand;
use App\Console\Commands\CarryPkpaSupervisorReplacementCommand;
use App\Console\Commands\CoreAcademicUnitCheckCommand;
use App\Console\Commands\CoreHealthCheckCommand;
use App\Console\Commands\CoreMappingCoverageCommand;
use App\Console\Commands\CoreModePreflightCommand;
use App\Console\Commands\DisplayAdapterCheckCommand;
use App\Console\Commands\ExternalDocumentReferencePreviewCommand;
use App\Console\Commands\IntegrationGapCheckCommand;
use App\Console\Commands\MasterDataReadCheckCommand;
use App\Console\Commands\PkpaDocumentOrphanAuditCommand;
use App\Console\Commands\PkpaE2ePrepareCommand;
use App\Console\Commands\PkpaHypercareStatusCommand;
use App\Console\Commands\PkpaIntegrityAuditCommand;
use App\Console\Commands\PkpaQueueHealthCommand;
use App\Console\Commands\ImportPkpaCompre2026Command;
use App\Console\Commands\SubmitPkpaCompre2026Command;
use App\Console\Commands\PlotPkpaPuskesmas2026Command;
use App\Console\Commands\ProductionReadinessGateCommand;
use App\Console\Commands\ProvisionCoreBridgeUserCommand;
use App\Console\Commands\ProvisionCoreBridgeUsersCommand;
use App\Console\Commands\PublishPkpaPuskesmas2026Command;
use App\Console\Commands\ReleaseCandidateGateCommand;
use App\Console\Commands\ReleaseSensitiveScanCommand;
use App\Console\Commands\ReopenPkpaPortfolioCommand;
use App\Console\Commands\RepairPkpaRotationDatesCommand;
use App\Console\Commands\RevisePkpaPbfPlacement2026Command;
use App\Console\Commands\SafaPublicInfoPreviewCommand;
use App\Console\Commands\SetupPkpaApotekAssessmentCommand;
use App\Console\Commands\SetupPkpaPreceptorAssessmentCommand;
use App\Console\Commands\SetupPuskesmasPortfolioRevisionCommand;
use App\Console\Commands\StagingRehearsalCheckCommand;
use App\Console\Commands\SwitchPkpaInternalValidationCommand;
use App\Console\Commands\SyncCoreMappingCommand;
use App\Console\Commands\TuDocumentPayloadPreviewCommand;
use App\Console\Commands\UiReadinessCheckCommand;
use App\Http\Middleware\AddSecurityHeaders;
use App\Http\Middleware\CheckRole;
use App\Http\Middleware\CheckUserActive;
use App\Http\Middleware\EnsureLocalAccountManagementEnabled;
use App\Http\Middleware\EnsureRoleSelected;
use App\Http\Middleware\EnsureStudentPlaceSelectionEnabled;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Session\TokenMismatchException;

require_once __DIR__.'/../app/helpers.php';

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withCommands([
        ImportPkpaCompre2026Command::class,
        SubmitPkpaCompre2026Command::class,
        PlotPkpaPuskesmas2026Command::class,
        PublishPkpaPuskesmas2026Command::class,
        SetupPuskesmasPortfolioRevisionCommand::class,
        AuditPkpaSupervisorContinuityCommand::class,
        CarryPkpaSupervisorReplacementCommand::class,
        SwitchPkpaInternalValidationCommand::class,
        AcademicUnitCleanupCommand::class,
        AssignmentCancelReconcileCommand::class,
        AuthBridgeCheckCommand::class,
        AuthBridgeSmokeTestCommand::class,
        AuthModeCommand::class,
        CoreAcademicUnitCheckCommand::class,
        CoreHealthCheckCommand::class,
        CoreMappingCoverageCommand::class,
        CoreModePreflightCommand::class,
        DisplayAdapterCheckCommand::class,
        ExternalDocumentReferencePreviewCommand::class,
        IntegrationGapCheckCommand::class,
        MasterDataReadCheckCommand::class,
        ProductionReadinessGateCommand::class,
        PkpaDocumentOrphanAuditCommand::class,
        PkpaE2ePrepareCommand::class,
        PkpaHypercareStatusCommand::class,
        PkpaIntegrityAuditCommand::class,
        PkpaQueueHealthCommand::class,
        RepairPkpaRotationDatesCommand::class,
        RevisePkpaPbfPlacement2026Command::class,
        ReopenPkpaPortfolioCommand::class,
        SetupPkpaApotekAssessmentCommand::class,
        SetupPkpaPreceptorAssessmentCommand::class,
        ProvisionCoreBridgeUserCommand::class,
        ProvisionCoreBridgeUsersCommand::class,
        ReleaseCandidateGateCommand::class,
        ReleaseSensitiveScanCommand::class,
        SafaPublicInfoPreviewCommand::class,
        StagingRehearsalCheckCommand::class,
        SyncCoreMappingCommand::class,
        TuDocumentPayloadPreviewCommand::class,
        UiReadinessCheckCommand::class,
    ])
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->web(replace: [\Illuminate\Session\Middleware\StartSession::class => \App\Http\Middleware\StartSession::class]);
        $middleware->append(AddSecurityHeaders::class);
        $middleware->alias([
            'active' => CheckUserActive::class,
            'role.selected' => EnsureRoleSelected::class,
            'role' => CheckRole::class,
            'local.accounts.enabled' => EnsureLocalAccountManagementEnabled::class,
            'student.place-selection.enabled' => EnsureStudentPlaceSelectionEnabled::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->render(function (\Illuminate\Validation\ValidationException $exception, Request $request) {
            if ($request->routeIs('management.pkpa-compre.sessions.replace-assessor', 'management.pkpa-compre.sessions.verify-eligibility')) {
                $exception->redirectTo(route('management.pkpa-compre.sessions.show', $request->route('session')));
            } elseif ($request->routeIs('management.pkpa-compre.sessions.submit-ready')) {
                $exception->redirectTo(route('management.pkpa-compre.sessions.index'));
            }

            return null;
        });
        $exceptions->render(function (TokenMismatchException $exception, Request $request) {
            if ($request->expectsJson()) {
                return response()->json([
                    'message' => 'Sesi Anda telah kedaluwarsa. Silakan login kembali.',
                ], 419);
            }

            return redirect()
                ->route('login')
                ->with('status', 'Sesi login kedaluwarsa. Silakan login kembali.');
        });
    })->create();
