<?php

namespace App\Config;

use App\Core\Schema as z;
use App\Core\ObjectSchema;

/**
 * NexHire Authoritative Request Validation Schemas (Zod-Equivalent)
 * Strictly bounds types, lengths, ranges, and formats for every form and API endpoint.
 */
class Schemas
{
    // =========================================================================
    // 1. AUTHENTICATION SCHEMAS
    // =========================================================================

    public static function login(): ObjectSchema
    {
        return z::object([
            'email'    => z::email()->max(254),
            'password' => z::string()->min(1, 'Password is required')->max(100),
            'remember' => z::boolean()->default(false)
        ])->strip();
    }

    public static function register(): ObjectSchema
    {
        return z::object([
            'full_name'             => z::string()->min(2, 'Name must be at least 2 characters')->max(100)->alphanumeric(),
            'email'                 => z::email()->max(254),
            'password'              => z::string()->min(8, 'Password must be at least 8 characters')->max(100),
            'password_confirmation' => z::string()->min(8)->max(100),
            'role'                  => z::enum(['jobseeker', 'recruiter']),
            'mobile'                => z::mobile()->optional(),
            'terms'                 => z::boolean()->default(false)
        ])->strip();
    }

    public static function forgotPassword(): ObjectSchema
    {
        return z::object([
            'email' => z::email()->max(254)
        ])->strip();
    }

    public static function resetPassword(): ObjectSchema
    {
        return z::object([
            'token'                 => z::string()->length(64, 'Token must be exactly 64 hexadecimal characters'),
            'password'              => z::string()->min(8, 'Password must be at least 8 characters')->max(100),
            'password_confirmation' => z::string()->min(8)->max(100)
        ])->strip();
    }

    public static function verifyOtp(): ObjectSchema
    {
        return z::object([
            'email'    => z::email()->max(254),
            'otp_code' => z::string()->length(6, 'OTP must be exactly 6 digits')->regex('/^[0-9]{6}$/', 'OTP must contain numbers only')
        ])->strip();
    }

    // =========================================================================
    // 2. JOB & RECRUITER SCHEMAS
    // =========================================================================

    public static function postJob(): ObjectSchema
    {
        return z::object([
            'title'          => z::string()->min(3, 'Job title must be at least 3 characters')->max(150),
            'category_id'    => z::int()->positive('Category ID must be a valid positive integer'),
            'job_type'       => z::enum(['full_time', 'part_time', 'contract', 'internship', 'remote']),
            'experience_min' => z::int()->min(0)->max(50)->default(0),
            'experience_max' => z::int()->min(0)->max(50)->default(0),
            'salary_min'     => z::number()->min(0)->max(100000000)->optional(),
            'salary_max'     => z::number()->min(0)->max(100000000)->optional(),
            'description'    => z::string()->min(20, 'Job description must be at least 20 characters')->max(50000),
            'requirements'   => z::string()->max(20000)->optional(),
            'benefits'       => z::string()->max(20000)->optional(),
            'location'       => z::string()->min(2, 'Location is required')->max(150),
            'state_id'       => z::int()->positive()->optional(),
            'district_id'    => z::int()->positive()->optional(),
            'taluka_id'      => z::int()->positive()->optional(),
            'village_id'     => z::int()->positive()->optional(),
            'pincode'        => z::pincode()->optional(),
            'deadline'       => z::date('Y-m-d')->optional(),
            'is_remote'      => z::boolean()->default(false),
            'vacancies'      => z::int()->min(1)->max(10000)->default(1)
        ])->strip();
    }

    public static function updateJobStatus(): ObjectSchema
    {
        return z::object([
            'status' => z::enum(['draft', 'pending_approval', 'active', 'paused', 'closed', 'expired'])
        ])->strip();
    }

    public static function scheduleInterview(): ObjectSchema
    {
        return z::object([
            'application_id'   => z::int()->positive(),
            'interview_type'   => z::enum(['video', 'phone', 'in_person', 'technical', 'hr']),
            'scheduled_at'     => z::date('Y-m-d H:i:s'),
            'duration_minutes' => z::int()->min(10)->max(240)->default(45),
            'meeting_link'     => z::url()->optional(),
            'notes'            => z::string()->max(2000)->optional()
        ])->strip();
    }

    public static function updateCompanyProfile(): ObjectSchema
    {
        return z::object([
            'company_name'   => z::string()->min(2, 'Company name is required')->max(150),
            'industry'       => z::string()->max(100)->optional(),
            'employee_count' => z::enum(['1-10', '11-50', '51-200', '201-500', '500+'])->optional(),
            'website'        => z::url()->optional(),
            'address'        => z::string()->max(255)->optional(),
            'pincode'        => z::pincode()->optional(),
            'description'    => z::string()->max(5000)->optional()
        ])->strip();
    }

    // =========================================================================
    // 3. JOB SEEKER SCHEMAS
    // =========================================================================

    public static function applyJob(): ObjectSchema
    {
        return z::object([
            'job_id'       => z::int()->positive('Job ID must be a valid positive integer'),
            'resume_path'  => z::string()->max(255)->optional(),
            'cover_letter' => z::string()->max(5000)->optional(),
            'answers'      => z::array()->max(50)->optional()
        ])->strip();
    }

    public static function withdrawApplication(): ObjectSchema
    {
        return z::object([
            'withdrawal_reason' => z::string()->min(3, 'Withdrawal reason must be at least 3 characters')->max(255),
            'withdrawal_notes'  => z::string()->max(2000)->optional()
        ])->strip();
    }

    public static function createJobAlert(): ObjectSchema
    {
        return z::object([
            'keywords'    => z::string()->min(2, 'Keywords required')->max(100),
            'category_id' => z::int()->positive()->optional(),
            'location'    => z::string()->max(100)->optional(),
            'frequency'   => z::enum(['daily', 'weekly', 'instant'])->default('daily')
        ])->strip();
    }

    public static function updateJobseekerProfile(): ObjectSchema
    {
        return z::object([
            'full_name'       => z::string()->min(2)->max(100),
            'headline'        => z::string()->max(150)->optional(),
            'bio'             => z::string()->max(3000)->optional(),
            'mobile'          => z::mobile()->optional(),
            'pincode'         => z::pincode()->optional(),
            'expected_salary' => z::number()->min(0)->max(100000000)->optional(),
            'skills'          => z::array(z::string()->max(50))->max(50)->optional()
        ])->strip();
    }

    // =========================================================================
    // 4. PUBLIC & API SCHEMAS
    // =========================================================================

    public static function contactForm(): ObjectSchema
    {
        return z::object([
            'name'    => z::string()->min(2, 'Name must be at least 2 characters')->max(100),
            'email'   => z::email()->max(254),
            'subject' => z::string()->min(3, 'Subject must be at least 3 characters')->max(200),
            'message' => z::string()->min(10, 'Message must be at least 10 characters')->max(5000)
        ])->strip();
    }

    public static function apiJobsList(): ObjectSchema
    {
        return z::object([
            'q'           => z::string()->max(100)->optional(),
            'category_id' => z::int()->positive()->optional(),
            'location'    => z::string()->max(100)->optional(),
            'job_type'    => z::enum(['full_time', 'part_time', 'contract', 'internship', 'remote'])->optional(),
            'page'        => z::int()->min(1)->default(1),
            'limit'       => z::int()->min(1)->max(100)->default(20)
        ])->strip();
    }

    public static function apiLocationPincode(): ObjectSchema
    {
        return z::object([
            'pincode' => z::pincode()
        ])->strip();
    }
}
