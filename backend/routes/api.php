<?php

use App\Http\Controllers\AcademicEventController;
use App\Http\Controllers\AcademicPeriodController;
use App\Http\Controllers\ActivityController;
use App\Http\Controllers\ActivityEvidenceController;
use App\Http\Controllers\AdvisorAssignmentController;
use App\Http\Controllers\AdvisoryController;
use App\Http\Controllers\AnnouncementController;
use App\Http\Controllers\AssignmentSubmissionController;
use App\Http\Controllers\AttendanceController;
use App\Http\Controllers\AttendanceQrController;
use App\Http\Controllers\AuditLogController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\BillingController;
use App\Http\Controllers\BiodataController;
use App\Http\Controllers\ClassCommentController;
use App\Http\Controllers\ClassForumController;
use App\Http\Controllers\ClassMaterialController;
use App\Http\Controllers\ClassOfferingController;
use App\Http\Controllers\CourseController;
use App\Http\Controllers\CurriculumController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DemoSwitchController;
use App\Http\Controllers\EvaluationController;
use App\Http\Controllers\EvidenceFileController;
use App\Http\Controllers\ExamCardController;
use App\Http\Controllers\ExamExemptionController;
use App\Http\Controllers\ExamSessionController;
use App\Http\Controllers\FinalProjectController;
use App\Http\Controllers\GradeController;
use App\Http\Controllers\GradeCorrectionController;
use App\Http\Controllers\GradeImportController;
use App\Http\Controllers\GraduationController;
use App\Http\Controllers\KrsController;
use App\Http\Controllers\LearningMeetingController;
use App\Http\Controllers\LecturerController;
use App\Http\Controllers\LetterController;
use App\Http\Controllers\LetterTypeController;
use App\Http\Controllers\LoginVerificationController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\PasswordResetController;
use App\Http\Controllers\PaymentProofController;
use App\Http\Controllers\ProfilePhotoController;
use App\Http\Controllers\PublicLetterVerifyController;
use App\Http\Controllers\RegistrationController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\RoomController;
use App\Http\Controllers\RoomLoanController;
use App\Http\Controllers\RoomRequestController;
use App\Http\Controllers\ScheduleController;
use App\Http\Controllers\SessionController;
use App\Http\Controllers\SkkmKindController;
use App\Http\Controllers\SkkmReportController;
use App\Http\Controllers\SkkmRuleController;
use App\Http\Controllers\StatusRequestController;
use App\Http\Controllers\StudentController;
use App\Http\Controllers\StudyProgramController;
use App\Http\Controllers\StudyProgramHeadController;
use App\Http\Controllers\SupportActivityController;
use App\Http\Controllers\UserController;
use App\Support\ApiResponse;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function () {
    Route::get('/health-check', fn () => ApiResponse::success([
        'status' => 'ok',
        'time' => now()->toIso8601String(),
    ]));

    // Pembatasan khusus login (5 gagal/menit per akun+IP) ada di AuthController.
    // throttle di sini hanya batas kasar per IP/pengguna.
    Route::post('/auth/login', [AuthController::class, 'login'])->middleware('throttle:100,1');
    // Refresh dan logout dibaca dari cookie httpOnly, jadi tanpa auth:sanctum (access token boleh sudah kedaluwarsa).
    Route::post('/auth/refresh', [SessionController::class, 'refresh'])->middleware('throttle:30,1');
    Route::post('/auth/logout', [SessionController::class, 'logout'])->middleware('throttle:30,1');
    // Langkah kedua login (kode email): publik karena belum ada sesi. Batas kasar per IP sama dengan login (jaringan kampus berbagi IP);
    // pengamannya tantangan acak, kode sekali pakai, dan batas percobaan per akun.
    Route::post('/auth/verify-email', [LoginVerificationController::class, 'verify'])->middleware('throttle:100,1');
    Route::post('/auth/resend-code', [LoginVerificationController::class, 'resend'])->middleware('throttle:100,1');
    // Lupa/reset password: publik, dibatasi per IP (batas per email ada di controller).
    Route::post('/auth/forgot-password', [PasswordResetController::class, 'forgot'])->middleware('throttle:5,1');
    Route::post('/auth/reset-password', [PasswordResetController::class, 'reset'])->middleware('throttle:10,1');
    // Verifikasi keaslian surat dari QR: publik, hanya baca, respons minimal, dibatasi per IP (docs/letters-signing.md).
    Route::get('/public/letters/verify/{code}', [PublicLetterVerifyController::class, 'show'])->middleware('throttle:30,1');

    Route::middleware('auth:sanctum')->group(function () {
        // FITUR SEMENTARA DEMO (docs/demo-switch.md): hapus tiga baris ini beserta DemoSwitchController.
        Route::get('/demo/accounts', [DemoSwitchController::class, 'accounts']);
        Route::post('/demo/switch', [DemoSwitchController::class, 'switch'])->middleware('throttle:30,1');
        Route::get('/me', [AuthController::class, 'me']);
        Route::post('/auth/logout-all', [SessionController::class, 'logoutAll']);
        // Ganti password butuh password lama: dibatasi 5 per menit per akun (S-01).
        Route::patch('/me', [AuthController::class, 'updateMe'])->middleware('throttle:5,1');
        // Foto profil milik sendiri (semua role); berkas dinormalkan server dan hanya dilayani lewat route ini.
        Route::get('/me/photo', [ProfilePhotoController::class, 'show']);
        Route::post('/me/photo', [ProfilePhotoController::class, 'store'])->middleware('throttle:10,1');
        Route::delete('/me/photo', [ProfilePhotoController::class, 'destroy']);

        // Pengelolaan akun: hanya Admin (user.manage).
        Route::middleware('permission:user.manage')->group(function () {
            Route::get('/users', [UserController::class, 'index']);
            Route::get('/users/{id}', [UserController::class, 'show']);
            Route::post('/users', [UserController::class, 'store']);
            Route::patch('/users/{id}', [UserController::class, 'update']);
            Route::put('/users/{id}/password', [UserController::class, 'resetPassword']);
        });

        // Lonceng notifikasi milik sendiri.
        Route::middleware('permission:notification.own')->group(function () {
            Route::get('/notifications', [NotificationController::class, 'index']);
            Route::get('/notifications/preferences', [NotificationController::class, 'preferences']);
            Route::put('/notifications/preferences', [NotificationController::class, 'savePreferences']);
            Route::post('/notifications/read-all', [NotificationController::class, 'readAll']);
            Route::post('/notifications/{id}/read', [NotificationController::class, 'read']);
        });

        // Beranda, pengumuman, pengajuan surat, kartu ujian (v1.26.0).
        Route::get('/dashboard', [DashboardController::class, 'index'])->middleware('permission:dashboard.read');
        Route::get('/announcements', [AnnouncementController::class, 'index'])->middleware('permission:announcement.read');
        Route::middleware('permission:announcement.manage')->group(function () {
            Route::post('/announcements', [AnnouncementController::class, 'store'])->middleware('throttle:20,1');
            Route::put('/announcements/{id}', [AnnouncementController::class, 'update']);
            Route::delete('/announcements/{id}', [AnnouncementController::class, 'destroy']);
        });
        Route::middleware('permission:letter.own')->group(function () {
            Route::get('/letters/mine', [LetterController::class, 'mine']);
            Route::post('/letters', [LetterController::class, 'store'])->middleware('throttle:10,1');
            Route::post('/letters/{id}/cancel', [LetterController::class, 'cancel']);
            Route::get('/letters/mine/{id}/document', [LetterController::class, 'mineDocument']);
        });
        Route::middleware('permission:letter.read')->group(function () {
            Route::get('/letters', [LetterController::class, 'index']);
            Route::get('/letter-types', [LetterTypeController::class, 'index']);
        });
        Route::middleware('permission:letter.manage')->group(function () {
            Route::post('/letters/{id}/decision', [LetterController::class, 'decision']);
            Route::get('/letters/{id}/document', [LetterController::class, 'document']);
        });
        Route::post('/letters/{id}/revoke', [LetterController::class, 'revoke'])->middleware(['permission:letter.revoke', 'throttle:20,1']);
        Route::middleware('permission:letter.types')->group(function () {
            Route::post('/letter-types', [LetterTypeController::class, 'store']);
            Route::patch('/letter-types/{id}', [LetterTypeController::class, 'update']);
        });
        Route::middleware('permission:advisory.own')->group(function () {
            Route::get('/advisory/mine', [AdvisoryController::class, 'mine']);
            Route::post('/advisory/mine/messages', [AdvisoryController::class, 'sendMine'])->middleware('throttle:30,1');
        });
        Route::middleware('permission:advisory.advisor')->group(function () {
            Route::get('/advisory/students', [AdvisoryController::class, 'students']);
            Route::get('/advisory/students/{id}', [AdvisoryController::class, 'show']);
            Route::post('/advisory/students/{id}/messages', [AdvisoryController::class, 'sendAdvisor'])->middleware('throttle:30,1');
        });
        Route::middleware('permission:status_request.own')->group(function () {
            Route::get('/status-requests/mine', [StatusRequestController::class, 'mine']);
            Route::post('/status-requests/mine', [StatusRequestController::class, 'store'])->middleware('throttle:10,1');
            Route::post('/status-requests/mine/cancel', [StatusRequestController::class, 'cancel']);
        });
        Route::get('/status-requests', [StatusRequestController::class, 'index'])->middleware('permission:status_request.read');
        Route::post('/status-requests/{id}/pa-decision', [StatusRequestController::class, 'paDecision'])->middleware('permission:status_request.decide_pa');
        Route::post('/status-requests/{id}/dean-decision', [StatusRequestController::class, 'deanDecision'])->middleware('permission:status_request.decide_dean');
        Route::middleware('permission:evaluation.own')->group(function () {
            Route::get('/evaluations/mine', [EvaluationController::class, 'mine']);
            Route::post('/evaluations/{classId}', [EvaluationController::class, 'submit'])->middleware('throttle:30,1');
        });
        Route::get('/class-offerings/{id}/evaluation', [EvaluationController::class, 'result'])->middleware('permission:evaluation.read');
        Route::get('/exam-card/mine', [ExamCardController::class, 'mine'])->middleware('permission:exam_card.own');
        Route::get('/exam-sessions', [ExamSessionController::class, 'index'])->middleware('permission:exam.schedule.read');
        Route::get('/exam-sessions/full', [ExamSessionController::class, 'full'])->middleware('permission:exam.schedule.full');
        Route::get('/class-offerings/{id}/exam-sessions/{kind}/participants', [ExamExemptionController::class, 'participants'])->middleware('permission:exam.schedule.read');
        Route::post('/class-offerings/{id}/exam-sessions/{kind}/align', [ExamSessionController::class, 'align'])->middleware('permission:exam.schedule.align');
        Route::middleware('permission:exam.exemption.manage')->group(function () {
            Route::put('/class-offerings/{id}/exam-sessions/{kind}/exemptions/{studentId}', [ExamExemptionController::class, 'grant']);
            Route::delete('/class-offerings/{id}/exam-sessions/{kind}/exemptions/{studentId}', [ExamExemptionController::class, 'revoke']);
        });
        Route::middleware('permission:exam.schedule.manage')->group(function () {
            Route::put('/class-offerings/{id}/exam-sessions/{kind}', [ExamSessionController::class, 'save']);
            Route::delete('/class-offerings/{id}/exam-sessions/{kind}', [ExamSessionController::class, 'destroy']);
        });

        Route::get('/audit-logs', [AuditLogController::class, 'index'])->middleware('permission:audit.read');

        // Master data (MST-01). Baca untuk semua role; tulis per izin di config/permissions.php.
        Route::middleware('permission:master.read')->group(function () {
            Route::get('/study-programs', [StudyProgramController::class, 'index']);
            Route::get('/study-programs/{id}', [StudyProgramController::class, 'show']);
            Route::get('/academic-periods', [AcademicPeriodController::class, 'index']);
            Route::get('/academic-periods/{id}', [AcademicPeriodController::class, 'show']);
            Route::get('/courses', [CourseController::class, 'index']);
            Route::get('/courses/{id}', [CourseController::class, 'show']);
            Route::get('/class-offerings', [ClassOfferingController::class, 'index']);
            Route::get('/class-offerings/{id}', [ClassOfferingController::class, 'show']);
            Route::get('/class-offerings/{id}/schedules', [ScheduleController::class, 'show']);
            Route::get('/curricula', [CurriculumController::class, 'index']);
            Route::get('/curricula/{id}', [CurriculumController::class, 'show']);
            Route::get('/rooms', [RoomController::class, 'index']);
            Route::get('/rooms/{id}', [RoomController::class, 'show']);
        });

        Route::get('/lecturers', [LecturerController::class, 'index'])->middleware('permission:lecturer.read');

        Route::middleware('permission:study_program.write')->group(function () {
            Route::post('/study-programs', [StudyProgramController::class, 'store']);
            Route::patch('/study-programs/{id}', [StudyProgramController::class, 'update']);
        });
        Route::put('/study-programs/{id}/head', [StudyProgramHeadController::class, 'update'])->middleware('permission:study_program.head');
        Route::get('/room-loans', [RoomLoanController::class, 'index'])->middleware('permission:room.loan.read');
        Route::post('/room-loans', [RoomLoanController::class, 'store'])->middleware('permission:room.loan.request');
        Route::post('/room-loans/{id}/cancel', [RoomLoanController::class, 'cancel'])->middleware('permission:room.loan.request');
        Route::post('/room-loans/{id}/decision', [RoomLoanController::class, 'decision'])->middleware('permission:room.loan.decide');
        Route::get('/room-requests', [RoomRequestController::class, 'index'])->middleware('permission:room.request.read');
        Route::post('/room-requests', [RoomRequestController::class, 'store'])->middleware('permission:room.request.create');
        Route::post('/room-requests/{id}/cancel', [RoomRequestController::class, 'cancel'])->middleware('permission:room.request.create');
        Route::post('/room-requests/{id}/apply', [RoomRequestController::class, 'apply'])->middleware('permission:room.request.create');
        Route::post('/room-requests/{id}/decision', [RoomRequestController::class, 'decision'])->middleware('permission:room.request.decide');
        Route::get('/rooms/{id}/day', [RoomController::class, 'day'])->middleware('permission:room.schedule');
        Route::middleware('permission:room.write')->group(function () {
            Route::post('/rooms', [RoomController::class, 'store']);
            Route::patch('/rooms/{id}', [RoomController::class, 'update']);
        });
        Route::get('/advisor-assignments', [AdvisorAssignmentController::class, 'index'])->middleware('permission:advisor.read');
        Route::get('/students', [StudentController::class, 'index'])->middleware('permission:advisor.read');
        Route::middleware('permission:advisor.manage')->group(function () {
            Route::post('/advisor-assignments', [AdvisorAssignmentController::class, 'store']);
            Route::post('/advisor-assignments/{id}/end', [AdvisorAssignmentController::class, 'end']);
        });
        Route::middleware('permission:period.write')->group(function () {
            Route::post('/academic-periods', [AcademicPeriodController::class, 'store']);
            Route::patch('/academic-periods/{id}', [AcademicPeriodController::class, 'update']);
        });
        Route::middleware('permission:course.write')->group(function () {
            Route::post('/courses', [CourseController::class, 'store']);
            Route::patch('/courses/{id}', [CourseController::class, 'update']);
        });
        Route::middleware('permission:curriculum.write')->group(function () {
            Route::post('/curricula', [CurriculumController::class, 'store']);
            Route::patch('/curricula/{id}', [CurriculumController::class, 'update']);
            Route::put('/curricula/{id}/courses', [CurriculumController::class, 'syncCourses']);
        });
        // Nilai (v1.17.0). Dosen pengampu mengelola nilai kelasnya; relasi dicek di controller.
        Route::get('/class-offerings/{id}/grades', [GradeController::class, 'show'])->middleware('permission:grade.class.read');
        Route::get('/class-offerings/{id}/grades/export', [GradeController::class, 'exportClass'])->middleware(['permission:grade.class.read', 'throttle:20,1']);
        Route::middleware('permission:grade.manage')->group(function () {
            Route::get('/class-offerings/{id}/assignment-scores', [AssignmentSubmissionController::class, 'scores']);
            Route::put('/class-offerings/{id}/grade-components', [GradeController::class, 'saveComponents']);
            Route::put('/class-offerings/{id}/grades', [GradeController::class, 'saveScores']);
            Route::post('/class-offerings/{id}/grades/import', [GradeImportController::class, 'store'])->middleware('throttle:20,1');
            Route::post('/class-offerings/{id}/grades/lock', [GradeController::class, 'lock']);
            Route::put('/class-offerings/{id}/grades/deferred', [GradeController::class, 'saveDeferred']);
            Route::post('/class-offerings/{id}/remedials', [GradeController::class, 'storeRemedial']);
        });
        Route::post('/class-offerings/{id}/grades/unlock', [GradeController::class, 'unlock'])->middleware('permission:grade.unlock');
        Route::get('/grades/mine', [GradeController::class, 'mine'])->middleware('permission:grade.own');
        Route::get('/grades/mine/export', [GradeController::class, 'mineExport'])->middleware(['permission:grade.own', 'throttle:20,1']);
        Route::get('/students/{id}/transcript', [GradeController::class, 'transcript'])->middleware('permission:grade.student.read');
        Route::get('/students/{id}/transcript/export', [GradeController::class, 'transcriptExport'])->middleware(['permission:grade.student.read', 'throttle:20,1']);
        Route::get('/grade-corrections', [GradeCorrectionController::class, 'index'])->middleware('permission:grade.correction.read');
        Route::post('/grade-corrections', [GradeCorrectionController::class, 'store'])->middleware('permission:grade.correct');
        Route::post('/grade-corrections/{id}/decision', [GradeCorrectionController::class, 'decision'])->middleware('permission:grade.correction.decide');
        Route::get('/class-offerings/{id}/meetings', [AttendanceController::class, 'meetings'])->middleware('permission:attendance.class.read');
        Route::get('/class-offerings/{id}/attendance', [AttendanceController::class, 'summary'])->middleware('permission:attendance.class.read');
        Route::get('/class-meetings/{id}', [AttendanceController::class, 'show'])->middleware('permission:attendance.class.read');
        Route::middleware('permission:attendance.manage')->group(function () {
            Route::post('/class-offerings/{id}/meetings', [AttendanceController::class, 'open']);
            Route::put('/class-meetings/{id}/attendance', [AttendanceController::class, 'save']);
            Route::get('/class-meetings/{id}/qr', [AttendanceQrController::class, 'show']);
            Route::post('/class-meetings/{id}/close', [AttendanceController::class, 'close']);
            Route::post('/class-meetings/{id}/reopen', [AttendanceController::class, 'reopen']);
        });
        Route::middleware('permission:attendance.reschedule')->group(function () {
            Route::patch('/class-meetings/{id}', [AttendanceController::class, 'reschedule']);
            Route::patch('/class-meetings/{id}/exam', [AttendanceController::class, 'exam']);
        });
        Route::post('/class-meetings/{id}/attendance/correction', [AttendanceController::class, 'correct'])->middleware('permission:attendance.correct');
        Route::post('/attendance/scan', [AttendanceQrController::class, 'scan'])->middleware(['permission:attendance.scan', 'throttle:30,1']);
        Route::get('/attendance/mine', [AttendanceController::class, 'mine'])->middleware('permission:attendance.own');
        Route::get('/class-offerings/{id}/materials', [ClassMaterialController::class, 'index'])->middleware('permission:class_material.manage');
        Route::post('/class-offerings/{id}/materials', [ClassMaterialController::class, 'store'])->middleware('permission:class_material.manage');
        Route::put('/class-materials/{id}', [ClassMaterialController::class, 'update'])->middleware('permission:class_material.manage');
        Route::delete('/class-materials/{id}', [ClassMaterialController::class, 'destroy'])->middleware('permission:class_material.manage');
        Route::post('/class-materials/{id}/file', [ClassMaterialController::class, 'uploadFile'])->middleware('permission:class_material.manage');
        Route::delete('/class-materials/{id}/file', [ClassMaterialController::class, 'deleteFile'])->middleware('permission:class_material.manage');
        Route::get('/class-materials/{id}/file', [ClassMaterialController::class, 'downloadFile'])->middleware('permission:class_material.file');
        Route::get('/class-materials/{id}/comments', [ClassCommentController::class, 'index'])->middleware('permission:class_material.comment');
        Route::post('/class-materials/{id}/comments', [ClassCommentController::class, 'store'])->middleware(['permission:class_material.comment', 'throttle:20,1']);
        Route::get('/forum/classes', [ClassForumController::class, 'classes'])->middleware('permission:class_forum.read');
        Route::get('/class-offerings/{id}/forum', [ClassForumController::class, 'index'])->middleware('permission:class_forum.read');
        Route::post('/class-offerings/{id}/forum', [ClassForumController::class, 'store'])->middleware(['permission:class_forum.manage', 'throttle:20,1']);
        Route::delete('/class-forum/{id}', [ClassForumController::class, 'destroy'])->middleware('permission:class_forum.manage');
        Route::get('/class-forum/{id}/comments', [ClassForumController::class, 'comments'])->middleware('permission:class_forum.read');
        Route::post('/class-forum/{id}/comments', [ClassForumController::class, 'comment'])->middleware(['permission:class_forum.comment', 'throttle:20,1']);
        Route::get('/class-assignments/{id}/submission', [AssignmentSubmissionController::class, 'mine'])->middleware('permission:assignment.submit');
        Route::post('/class-assignments/{id}/submission', [AssignmentSubmissionController::class, 'submit'])->middleware(['permission:assignment.submit', 'throttle:10,1']);
        Route::get('/class-assignments/{id}/submissions', [AssignmentSubmissionController::class, 'index'])->middleware('permission:class_material.manage');
        Route::get('/class-assignments/{id}/submissions/{studentId}/log', [AssignmentSubmissionController::class, 'log'])->middleware('permission:class_material.manage');
        Route::put('/assignment-submissions/{id}/grade', [AssignmentSubmissionController::class, 'grade'])->middleware('permission:class_material.manage');
        Route::get('/assignment-submissions/{id}/file', [AssignmentSubmissionController::class, 'download'])->middleware('permission:class_material.file');
        Route::get('/materials/mine', [ClassMaterialController::class, 'mine'])->middleware('permission:class_material.mine');
        Route::get('/schedule/academic', [ScheduleController::class, 'academic'])->middleware('permission:schedule.academic.read');
        Route::get('/schedule/learning', [ScheduleController::class, 'learning'])->middleware('permission:schedule.mine');
        Route::get('/schedule/learning/{classId}/{number}', [LearningMeetingController::class, 'show'])->whereNumber('number')->middleware('permission:schedule.mine');
        Route::post('/schedule/learning/{classId}/{number}/comments', [LearningMeetingController::class, 'comment'])->whereNumber('number')->middleware(['permission:schedule.mine', 'throttle:20,1']);
        Route::get('/academic-events', [AcademicEventController::class, 'index'])->middleware('permission:calendar.read');
        Route::middleware('permission:calendar.manage')->group(function () {
            Route::post('/academic-events', [AcademicEventController::class, 'store']);
            Route::put('/academic-events/{id}', [AcademicEventController::class, 'update']);
            Route::delete('/academic-events/{id}', [AcademicEventController::class, 'destroy']);
        });
        Route::get('/schedule/mine', [ScheduleController::class, 'mine'])->middleware('permission:schedule.mine');
        // KRS (v1.15.0). /krs/mine didaftarkan sebelum /krs/{id} supaya "mine" tidak dibaca sebagai id.
        // Tagihan (v1.22.0).
        Route::middleware('permission:billing.manage')->group(function () {
            Route::get('/billing/rates', [BillingController::class, 'rates']);
            Route::put('/billing/rates', [BillingController::class, 'saveRates']);
            Route::post('/billing/invoices/generate', [BillingController::class, 'generate']);
            Route::post('/billing/invoices/issue', [BillingController::class, 'issue']);
            Route::get('/billing/invoices', [BillingController::class, 'index']);
            Route::get('/billing/invoices/{id}', [BillingController::class, 'show']);
            Route::post('/billing/invoices/{id}/cancel', [BillingController::class, 'cancel']);
            Route::post('/billing/invoices/{id}/payments', [BillingController::class, 'pay']);
            Route::post('/billing/payments/{id}/reverse', [BillingController::class, 'reverse']);
            Route::post('/billing/invoices/{id}/installments', [BillingController::class, 'setInstallments']);
            Route::delete('/billing/invoices/{id}/installments', [BillingController::class, 'clearInstallments']);
            Route::post('/billing/invoices/{id}/late-fees', [BillingController::class, 'applyLateFees']);
            Route::get('/billing/proofs', [PaymentProofController::class, 'index']);
            Route::get('/billing/proofs/{id}/file', [PaymentProofController::class, 'file']);
            Route::post('/billing/proofs/{id}/approve', [PaymentProofController::class, 'approve']);
            Route::post('/billing/proofs/{id}/reject', [PaymentProofController::class, 'reject']);
            Route::get('/billing/waivers', [BillingController::class, 'waivers']);
            Route::post('/billing/waivers', [BillingController::class, 'grantWaiver']);
            Route::delete('/billing/waivers/{id}', [BillingController::class, 'revokeWaiver']);
        });
        Route::get('/billing/mine', [BillingController::class, 'mine'])->middleware('permission:billing.own');
        Route::get('/billing/mine/{id}/qris', [BillingController::class, 'qris'])->middleware('permission:billing.own');
        Route::get('/billing/mine/bank', [PaymentProofController::class, 'bank'])->middleware('permission:billing.own');
        Route::post('/billing/mine/{id}/proofs', [PaymentProofController::class, 'store'])->middleware(['permission:billing.own', 'throttle:10,1']);
        Route::delete('/billing/mine/proofs/{id}', [PaymentProofController::class, 'withdraw'])->middleware('permission:billing.own');
        Route::get('/billing/mine/proofs/{id}/file', [PaymentProofController::class, 'mineFile'])->middleware('permission:billing.own');
        Route::get('/registration/mine', [RegistrationController::class, 'mine'])->middleware('permission:billing.own');
        Route::get('/registration', [RegistrationController::class, 'index'])->middleware('permission:registration.read');
        Route::get('/billing/status', [BillingController::class, 'status'])->middleware('permission:billing.status');
        Route::get('/billing/summary', [BillingController::class, 'summary'])->middleware('permission:billing.summary');
        Route::get('/reports/overview', [ReportController::class, 'overview'])->middleware('permission:report.view');
        Route::get('/reports/grades/export', [ReportController::class, 'gradesExport'])->middleware(['permission:report.grades.export', 'throttle:20,1']);

        Route::middleware('permission:krs.own')->group(function () {
            Route::get('/krs/mine', [KrsController::class, 'mine']);
            Route::get('/krs/mine/history', [KrsController::class, 'historyMine']);
            Route::get('/krs/mine/semesters', [KrsController::class, 'semestersMine']);
            Route::get('/krs/mine/options', [KrsController::class, 'options']);
            Route::put('/krs/mine/classes', [KrsController::class, 'saveClasses']);
            Route::post('/krs/mine/submit', [KrsController::class, 'submit']);
        });
        Route::middleware('permission:krs.read')->group(function () {
            Route::get('/krs', [KrsController::class, 'index']);
            Route::get('/krs/{id}', [KrsController::class, 'show']);
            Route::get('/krs/{id}/history', [KrsController::class, 'history']);
        });
        Route::post('/krs/{id}/cancel', [KrsController::class, 'cancel'])->middleware('permission:krs.override');
        Route::post('/krs/{id}/override', [KrsController::class, 'override'])->middleware('permission:krs.override');
        Route::post('/krs/{id}/decision', [KrsController::class, 'decision'])->middleware('permission:krs.decide');

        Route::middleware('permission:class.write')->group(function () {
            Route::post('/class-offerings', [ClassOfferingController::class, 'store']);
            Route::patch('/class-offerings/{id}', [ClassOfferingController::class, 'update']);
            Route::put('/class-offerings/{id}/schedules', [ScheduleController::class, 'replace']);
        });
        // Biodata, aktivitas/SKPI, kegiatan pendukung, tugas akhir, yudisium
        Route::middleware('permission:biodata.own')->group(function () {
            Route::get('/biodata/mine', [BiodataController::class, 'mine']);
            Route::put('/biodata/mine', [BiodataController::class, 'update']);
            Route::get('/biodata/mine/log', [BiodataController::class, 'log']);
        });
        Route::middleware('permission:biodata.read')->group(function () {
            Route::get('/biodata', [BiodataController::class, 'index']);
            Route::get('/biodata/{id}', [BiodataController::class, 'show']);
        });
        Route::post('/biodata/{id}/validate', [BiodataController::class, 'validateProfile'])->middleware('permission:biodata.validate');

        Route::middleware('permission:activity.own')->group(function () {
            Route::get('/activities/mine', [ActivityController::class, 'mine']);
            Route::get('/activities/lecturers', [ActivityController::class, 'lecturers']);
            Route::post('/activities', [ActivityController::class, 'store']);
            Route::put('/activities/{id}', [ActivityController::class, 'update']);
            Route::delete('/activities/{id}', [ActivityController::class, 'destroy']);
            Route::get('/skpi/mine', [ActivityController::class, 'skpiMine']);
        });
        Route::middleware('permission:activity.read')->group(function () {
            Route::get('/activities', [ActivityController::class, 'index']);
            Route::get('/skpi/{id}', [ActivityController::class, 'skpiOf']);
        });
        Route::post('/activities/{id}/evidences', [ActivityEvidenceController::class, 'upload'])->middleware('permission:evidence.upload');
        Route::delete('/activities/{id}/evidences/{evidenceId}', [ActivityEvidenceController::class, 'delete'])->middleware('permission:evidence.upload');
        Route::get('/activities/{id}/evidences/{evidenceId}/file', [ActivityEvidenceController::class, 'download'])->middleware('permission:evidence.download');
        foreach (['support-activities' => ['support', 'evidence.upload', 'evidence.download'], 'final-projects' => ['final', 'final.own', 'final.file']] as $path => [$kind, $up, $down]) {
            Route::post("/$path/{id}/file", [EvidenceFileController::class, 'upload'])->defaults('kind', $kind)->middleware("permission:$up");
            Route::delete("/$path/{id}/file", [EvidenceFileController::class, 'delete'])->defaults('kind', $kind)->middleware("permission:$up");
            Route::get("/$path/{id}/file", [EvidenceFileController::class, 'download'])->defaults('kind', $kind)->middleware("permission:$down");
        }
        Route::get('/activities/assigned', [ActivityController::class, 'assigned'])->middleware('permission:activity.confirm');
        Route::post('/activities/{id}/confirm', [ActivityController::class, 'confirm'])->middleware('permission:activity.confirm');
        Route::get('/skkm/kinds', [SkkmKindController::class, 'index'])->middleware('permission:skkm.rule.read');
        Route::post('/skkm/kinds', [SkkmKindController::class, 'store'])->middleware('permission:skkm.rule.manage');
        Route::patch('/skkm/kinds/{id}', [SkkmKindController::class, 'update'])->middleware('permission:skkm.rule.manage');
        Route::get('/skkm/summary', [SkkmReportController::class, 'index'])->middleware('permission:skkm.report');
        Route::get('/skkm/summary/export', [SkkmReportController::class, 'export'])->middleware('permission:skkm.report');
        Route::get('/skkm/rules', [SkkmRuleController::class, 'index'])->middleware('permission:skkm.rule.read');
        Route::post('/skkm/rules', [SkkmRuleController::class, 'store'])->middleware('permission:skkm.rule.manage');
        Route::patch('/skkm/rules/{id}', [SkkmRuleController::class, 'update'])->middleware('permission:skkm.rule.manage');
        Route::delete('/skkm/rules/{id}', [SkkmRuleController::class, 'destroy'])->middleware('permission:skkm.rule.manage');
        Route::post('/activities/{id}/decision', [ActivityController::class, 'decision'])->middleware('permission:activity.validate');
        Route::post('/activities/{id}/revoke', [ActivityController::class, 'revoke'])->middleware('permission:activity.validate');

        Route::middleware('permission:support.own')->group(function () {
            Route::get('/support-activities/mine', [SupportActivityController::class, 'mine']);
            Route::post('/support-activities', [SupportActivityController::class, 'store']);
            Route::post('/support-activities/{id}/cancel', [SupportActivityController::class, 'cancel']);
        });
        Route::middleware('permission:support.read')->get('/support-activities', [SupportActivityController::class, 'index']);
        Route::middleware('permission:support.manage')->group(function () {
            Route::post('/support-activities/{id}/decision', [SupportActivityController::class, 'decision']);
            Route::post('/support-activities/{id}/revoke', [SupportActivityController::class, 'revoke']);
            Route::post('/support-activities/{id}/complete', [SupportActivityController::class, 'complete']);
        });

        Route::middleware('permission:final.own')->group(function () {
            Route::get('/final-project/mine', [FinalProjectController::class, 'mine']);
            Route::post('/final-project', [FinalProjectController::class, 'store']);
        });
        Route::get('/final-projects', [FinalProjectController::class, 'index'])->middleware('permission:final.read');
        Route::middleware('permission:final.manage')->group(function () {
            Route::post('/final-projects/{id}/decision', [FinalProjectController::class, 'decision']);
            Route::post('/final-projects/{id}/schedule', [FinalProjectController::class, 'schedule']);
            Route::post('/final-projects/{id}/result', [FinalProjectController::class, 'result']);
        });
        Route::get('/final-projects/{id}', [FinalProjectController::class, 'show'])->middleware('permission:final.view');
        Route::post('/final-projects/{id}/notes', [FinalProjectController::class, 'addNote'])->middleware('permission:final.note');

        Route::middleware('permission:graduation.own')->group(function () {
            Route::get('/graduation/mine', [GraduationController::class, 'mine']);
            Route::post('/graduation', [GraduationController::class, 'store']);
        });
        Route::get('/graduation', [GraduationController::class, 'index'])->middleware('permission:graduation.read');
        Route::post('/graduation/{id}/decision', [GraduationController::class, 'decision'])->middleware('permission:graduation.decide');
    });
});
