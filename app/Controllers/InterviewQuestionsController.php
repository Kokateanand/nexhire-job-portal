<?php
/**
 * NexHire — Interview Questions Controller
 * Crowdsourced interview questions database with admin moderation
 */
class InterviewQuestionsController extends Controller {

    /**
     * Public listing of approved interview questions
     */
    public function index(): void {
        if (!$this->requireModuleEnabled('module_interview_questions_enabled', 'Interview Questions')) return;
        $company = trim((string)($_GET['company'] ?? ''));
        $role = trim((string)($_GET['role'] ?? ''));
        $type = trim((string)($_GET['type'] ?? ''));
        $difficulty = trim((string)($_GET['difficulty'] ?? ''));
        $page = max(1, (int)($_GET['page'] ?? 1));
        $perPage = 20;

        $data = \App\Services\InterviewQuestionService::listPublic(
            $company,
            $role,
            $type,
            $difficulty,
            $page,
            $perPage,
            Session::isLoggedIn() ? (int)Session::userId() : null
        );
        $total = $data['total'];

        $siteName = function_exists('getSetting') ? getSetting('site_name', APP_NAME) : APP_NAME;
        $this->view('pages.interview-questions', [
            'pageTitle'       => 'Interview Questions Database | ' . $siteName,
            'metaDescription' => 'Browse real interview questions, coding assessments, and behavioral interview questions asked by top tech employers and companies.',
            'metaKeywords'    => 'interview questions and answers, technical interview prep, coding round questions, HR interview questions, company specific interview questions, system design interview',
            'questions'       => $data['questions'],
            'myUpvotes' => $data['myUpvotes'],
            'total' => $total,
            'totalPages' => ceil($total / $perPage),
            'currentPage' => $page,
            'company' => $company,
            'role' => $role,
            'type' => $type,
            'difficulty' => $difficulty,
            'popularCompanies' => $data['popularCompanies'],
            'popularRoles' => $data['popularRoles'],
        ]);
    }

    /**
     * Submit interview question (Community contribution)
     */
    public function submit(): void {
        if (!$this->requireModuleEnabled('module_interview_questions_enabled', 'Interview Questions')) return;
        $this->requireAuth();
        if (!$this->validateCsrf()) return;

        $companyName = trim(strip_tags((string) $this->input('company_name', '')));
        $roleTitle = trim(strip_tags((string) $this->input('role_title', '')));
        $question = trim(strip_tags((string) $this->input('question', '')));
        $answerHint = trim(strip_tags((string) $this->input('answer_hint', '')));
        $difficulty = strtolower(trim((string) $this->input('difficulty', 'medium')));
        $questionType = strtolower(trim((string) $this->input('question_type', 'technical')));

        if (mb_strlen($roleTitle) < 2 || mb_strlen($roleTitle) > 150) {
            $this->flash('error', 'Please enter a valid job role title (2 to 150 characters).');
            $this->back();
            return;
        }
        if (mb_strlen($question) < 10 || mb_strlen($question) > 2000) {
            $this->flash('error', 'Please enter an interview question of at least 10 characters.');
            $this->back();
            return;
        }
        if (!in_array($difficulty, ['easy', 'medium', 'hard'], true)) {
            $this->flash('error', 'Invalid difficulty value selected.');
            $this->back();
            return;
        }
        if (!in_array($questionType, ['technical', 'hr', 'behavioral', 'aptitude'], true)) {
            $this->flash('error', 'Invalid question type selected.');
            $this->back();
            return;
        }

        \App\Services\InterviewQuestionService::submitQuestion(
            $companyName !== '' ? mb_substr($companyName, 0, 150) : null,
            $roleTitle,
            $question,
            $answerHint !== '' ? mb_substr($answerHint, 0, 3000) : null,
            $difficulty,
            $questionType,
            (int)Session::userId()
        );

        $this->flash('success', 'Question submitted! It will appear after admin approval.');
        $this->back();
    }

    /**
     * Upvote a question (AJAX) - Togglable with interview_question_upvotes
     */
    public function upvote(string $id): void {
        if (!$this->requireModuleEnabled('module_interview_questions_enabled', 'Interview Questions')) return;
        $this->requireAuth();
        if (!$this->validateCsrf()) return;

        $qId = (int)$id;
        $userId = (int)Session::userId();
        $result = \App\Services\InterviewQuestionService::toggleUpvote($qId, $userId);
        if ($result === null) {
            $this->json(['error' => 'Question not found or not approved'], 404);
            return;
        }

        $upvoted = $result['upvoted'];
        $this->json([
            'success' => true,
            'upvoted' => $upvoted,
            'upvotes' => $result['upvotes'],
            'message' => $upvoted ? 'Question upvoted successfully!' : 'Upvote removed.'
        ]);
    }

    /**
     * Display detailed interview preparation dashboard for an individual company
     */
    public function company(string $slug): void {
        if (!$this->requireModuleEnabled('module_interview_questions_enabled', 'Interview Questions')) return;
        $data = \App\Services\InterviewQuestionService::getCompanyQuestions($slug);
        if ($data === null) {
            http_response_code(404);
            header('X-Robots-Tag: noindex, follow');
            $this->view('errors.404', ['pageTitle' => 'Company Interview Guide Not Found']);
            return;
        }
        $company = $data['company'];
        $groupedQuestions = $data['grouped'];
        
        $siteName = function_exists('getSetting') ? getSetting('site_name', APP_NAME) : APP_NAME;
        $this->view('pages.interview-questions-company', [
            'pageTitle'       => $company['name'] . ' Interview Questions & Recruitment Process | ' . $siteName,
            'metaDescription' => 'Real interview questions, hiring rounds, and technical assessment experiences reported by candidates interviewed at ' . ($company['name'] ?? 'Company') . '.',
            'company'         => $company,
            'questionsCount'  => $data['questionsCount'],
            'technical' => $groupedQuestions['technical'],
            'behavioral' => $groupedQuestions['behavioral'],
            'hr' => $groupedQuestions['hr'],
            'aptitude' => $groupedQuestions['aptitude']
        ]);
    }
}
