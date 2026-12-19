<?php
/**
 * NexHire — Skill Assessments Controller
 */
class AssessmentController extends Controller {
    
    public function __construct() {
        $this->requireRole(ROLE_JOBSEEKER);
    }
    
    /**
     * List all assessments
     */
    public function index(): void {
        $userId = (int)Session::userId();
        $data = \App\Services\AssessmentService::getListingData($userId);

        $this->view('jobseeker.assessments', [
            'pageTitle'      => 'Skill Assessments',
            'assessments'    => $data['assessments'],
            'attemptsBySlug' => $data['attemptsBySlug'],
        ], 'dashboard');
    }

    /**
     * Start an assessment with server-side attempt tracking, timer persistence, and cooldown check
     */
    public function take(string $slug): void {
        $userId = (int)Session::userId();
        $res = \App\Services\AssessmentService::prepareAttempt($userId, $slug);

        if ($res['status'] === 'not_found') {
            $this->flash('error', 'Assessment not found.');
            $this->redirect(url('/seeker/assessments'));
            return;
        }
        if ($res['status'] === 'cooldown') {
            $remainingHours = (float)($res['remainingHours'] ?? 1);
            $this->flash('warning', "Cooldown period active for this assessment. You can retry in {$remainingHours} hour(s).");
            $this->redirect(url('/seeker/assessments'));
            return;
        }

        $durationSeconds = (int)($res['durationSeconds'] ?? 300);
        $remainingSeconds = (int)($res['remainingSeconds'] ?? 300);
        $attemptToken = (string)($res['attemptToken'] ?? '');
        $assessment = (array)($res['assessment'] ?? []);

        $_SESSION['assessment_attempt'][$slug] = [
            'attempt_id' => (int)($res['attemptId'] ?? 0),
            'token'      => $attemptToken,
            'started_at' => time() - ($durationSeconds - $remainingSeconds),
        ];

        $this->view('jobseeker.take-assessment', [
            'pageTitle'        => 'Take Assessment — ' . ($assessment['title'] ?? ''),
            'assessment'       => $assessment,
            'questions'        => $res['questions'] ?? [],
            'attemptToken'     => $attemptToken,
            'remainingSeconds' => $remainingSeconds,
        ], 'dashboard');
    }

    /**
     * Submit assessment answers, grade with server-side authoritative answers, enforce timers and idempotency
     */
    public function submit(string $slug): void {
        if (!$this->validateCsrf()) return;

        $userId = (int)Session::userId();
        $token = $this->input('attempt_token') ?: ($_SESSION['assessment_attempt'][$slug]['token'] ?? null);
        $submittedAnswers = $_POST['answers'] ?? [];
        if (!is_array($submittedAnswers)) {
            $submittedAnswers = [];
        }

        $res = \App\Services\AssessmentService::gradeAndRecordSubmission(
            $userId,
            $slug,
            is_string($token) ? $token : null,
            $submittedAnswers
        );

        if ($res['status'] === 'not_found') {
            $this->flash('error', 'Assessment not found.');
            $this->redirect(url('/seeker/assessments'));
            return;
        }
        if ($res['status'] === 'already_submitted') {
            $this->flash('error', 'This assessment attempt has already been submitted.');
            $this->redirect(url('/seeker/assessments'));
            return;
        }
        if ($res['status'] === 'cooldown') {
            $remainingHours = (float)($res['remainingHours'] ?? 1);
            $this->flash('error', "Cannot bypass cooldown. Next attempt allowed in {$remainingHours} hour(s).");
            $this->redirect(url('/seeker/assessments'));
            return;
        }

        unset($_SESSION['assessment_attempt'][$slug]);

        $assessment = (array)($res['assessment'] ?? []);
        $score = (int)($res['score'] ?? 0);
        $passed = (int)($res['passed'] ?? 0);
        $isExpired = (bool)($res['isExpired'] ?? false);

        if ($passed) {
            $this->flash('success', "Congratulations! You passed with {$score}% and earned the verified {$assessment['title']} badge.");
        } elseif ($isExpired) {
            $this->flash('warning', 'Assessment time expired. Answers were auto-graded.');
        } else {
            $this->flash('info', "Assessment completed. You scored {$score}% (passing score: {$assessment['passing_score']}%). Review your answers below.");
        }

        $this->view('jobseeker.assessment-result', [
            'pageTitle'      => 'Assessment Result — ' . ($assessment['title'] ?? ''),
            'assessment'     => $assessment,
            'score'          => $score,
            'passed'         => $passed,
            'isExpired'      => $isExpired,
            'correctCount'   => (int)($res['correctCount'] ?? 0),
            'totalQuestions' => (int)($res['totalQuestions'] ?? 0),
        ], 'dashboard');
    }
}
