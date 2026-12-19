-- =============================================================================
-- NexHire - Authoritative PostgreSQL & Supabase Row-Level Security (RLS)
-- Generated: 2026-11-26 05:43:32
-- Standards: OWASP ASVS 4.0 / CWE-639 (Authorization Bypass Through IDOR)
-- Compatibility: Supabase / PostgreSQL 14+
-- =============================================================================

-- Enable PostgreSQL pgcrypto extension for UUIDs and auth helpers if needed
CREATE EXTENSION IF NOT EXISTS "pgcrypto";

-- -----------------------------------------------------------------------------
-- Table: users
-- -----------------------------------------------------------------------------
ALTER TABLE IF EXISTS "users" ENABLE ROW LEVEL SECURITY;
ALTER TABLE IF EXISTS "users" FORCE ROW LEVEL SECURITY;

CREATE POLICY "admin_full_access_users" ON "users"
    FOR ALL TO authenticated
    USING ((current_setting('request.jwt.claims', true)::jsonb ->> 'role') IN ('admin', 'super_admin'))
    WITH CHECK ((current_setting('request.jwt.claims', true)::jsonb ->> 'role') IN ('admin', 'super_admin'));

CREATE POLICY "owner_select_users" ON "users"
    FOR SELECT TO authenticated
    USING (auth.uid()::text = "id"::text);

CREATE POLICY "owner_insert_users" ON "users"
    FOR INSERT TO authenticated
    WITH CHECK (auth.uid()::text = "id"::text);

CREATE POLICY "owner_update_users" ON "users"
    FOR UPDATE TO authenticated
    USING (auth.uid()::text = "id"::text)
    WITH CHECK (auth.uid()::text = "id"::text);

CREATE POLICY "owner_delete_users" ON "users"
    FOR DELETE TO authenticated
    USING (auth.uid()::text = "id"::text);

-- -----------------------------------------------------------------------------
-- Table: login_attempts
-- -----------------------------------------------------------------------------
ALTER TABLE IF EXISTS "login_attempts" ENABLE ROW LEVEL SECURITY;
ALTER TABLE IF EXISTS "login_attempts" FORCE ROW LEVEL SECURITY;

CREATE POLICY "admin_full_access_login_attempts" ON "login_attempts"
    FOR ALL TO authenticated
    USING ((current_setting('request.jwt.claims', true)::jsonb ->> 'role') IN ('admin', 'super_admin'))
    WITH CHECK ((current_setting('request.jwt.claims', true)::jsonb ->> 'role') IN ('admin', 'super_admin'));

-- -----------------------------------------------------------------------------
-- Table: otp_codes
-- -----------------------------------------------------------------------------
ALTER TABLE IF EXISTS "otp_codes" ENABLE ROW LEVEL SECURITY;
ALTER TABLE IF EXISTS "otp_codes" FORCE ROW LEVEL SECURITY;

CREATE POLICY "admin_full_access_otp_codes" ON "otp_codes"
    FOR ALL TO authenticated
    USING ((current_setting('request.jwt.claims', true)::jsonb ->> 'role') IN ('admin', 'super_admin'))
    WITH CHECK ((current_setting('request.jwt.claims', true)::jsonb ->> 'role') IN ('admin', 'super_admin'));

CREATE POLICY "owner_select_otp_codes" ON "otp_codes"
    FOR SELECT TO authenticated
    USING (auth.uid()::text = "user_id"::text);

CREATE POLICY "owner_insert_otp_codes" ON "otp_codes"
    FOR INSERT TO authenticated
    WITH CHECK (auth.uid()::text = "user_id"::text);

CREATE POLICY "owner_update_otp_codes" ON "otp_codes"
    FOR UPDATE TO authenticated
    USING (auth.uid()::text = "user_id"::text)
    WITH CHECK (auth.uid()::text = "user_id"::text);

CREATE POLICY "owner_delete_otp_codes" ON "otp_codes"
    FOR DELETE TO authenticated
    USING (auth.uid()::text = "user_id"::text);

-- -----------------------------------------------------------------------------
-- Table: password_resets
-- -----------------------------------------------------------------------------
ALTER TABLE IF EXISTS "password_resets" ENABLE ROW LEVEL SECURITY;
ALTER TABLE IF EXISTS "password_resets" FORCE ROW LEVEL SECURITY;

CREATE POLICY "admin_full_access_password_resets" ON "password_resets"
    FOR ALL TO authenticated
    USING ((current_setting('request.jwt.claims', true)::jsonb ->> 'role') IN ('admin', 'super_admin'))
    WITH CHECK ((current_setting('request.jwt.claims', true)::jsonb ->> 'role') IN ('admin', 'super_admin'));

CREATE POLICY "owner_select_password_resets" ON "password_resets"
    FOR SELECT TO authenticated
    USING (auth.uid()::text = "user_id"::text);

CREATE POLICY "owner_insert_password_resets" ON "password_resets"
    FOR INSERT TO authenticated
    WITH CHECK (auth.uid()::text = "user_id"::text);

CREATE POLICY "owner_update_password_resets" ON "password_resets"
    FOR UPDATE TO authenticated
    USING (auth.uid()::text = "user_id"::text)
    WITH CHECK (auth.uid()::text = "user_id"::text);

CREATE POLICY "owner_delete_password_resets" ON "password_resets"
    FOR DELETE TO authenticated
    USING (auth.uid()::text = "user_id"::text);

-- -----------------------------------------------------------------------------
-- Table: personal_access_tokens
-- -----------------------------------------------------------------------------
ALTER TABLE IF EXISTS "personal_access_tokens" ENABLE ROW LEVEL SECURITY;
ALTER TABLE IF EXISTS "personal_access_tokens" FORCE ROW LEVEL SECURITY;

CREATE POLICY "admin_full_access_personal_access_tokens" ON "personal_access_tokens"
    FOR ALL TO authenticated
    USING ((current_setting('request.jwt.claims', true)::jsonb ->> 'role') IN ('admin', 'super_admin'))
    WITH CHECK ((current_setting('request.jwt.claims', true)::jsonb ->> 'role') IN ('admin', 'super_admin'));

CREATE POLICY "owner_select_personal_access_tokens" ON "personal_access_tokens"
    FOR SELECT TO authenticated
    USING (auth.uid()::text = "user_id"::text);

CREATE POLICY "owner_insert_personal_access_tokens" ON "personal_access_tokens"
    FOR INSERT TO authenticated
    WITH CHECK (auth.uid()::text = "user_id"::text);

CREATE POLICY "owner_update_personal_access_tokens" ON "personal_access_tokens"
    FOR UPDATE TO authenticated
    USING (auth.uid()::text = "user_id"::text)
    WITH CHECK (auth.uid()::text = "user_id"::text);

CREATE POLICY "owner_delete_personal_access_tokens" ON "personal_access_tokens"
    FOR DELETE TO authenticated
    USING (auth.uid()::text = "user_id"::text);

-- -----------------------------------------------------------------------------
-- Table: jobseeker_profiles
-- -----------------------------------------------------------------------------
ALTER TABLE IF EXISTS "jobseeker_profiles" ENABLE ROW LEVEL SECURITY;
ALTER TABLE IF EXISTS "jobseeker_profiles" FORCE ROW LEVEL SECURITY;

CREATE POLICY "admin_full_access_jobseeker_profiles" ON "jobseeker_profiles"
    FOR ALL TO authenticated
    USING ((current_setting('request.jwt.claims', true)::jsonb ->> 'role') IN ('admin', 'super_admin'))
    WITH CHECK ((current_setting('request.jwt.claims', true)::jsonb ->> 'role') IN ('admin', 'super_admin'));

CREATE POLICY "owner_select_jobseeker_profiles" ON "jobseeker_profiles"
    FOR SELECT TO authenticated
    USING (auth.uid()::text = "user_id"::text);

CREATE POLICY "owner_insert_jobseeker_profiles" ON "jobseeker_profiles"
    FOR INSERT TO authenticated
    WITH CHECK (auth.uid()::text = "user_id"::text);

CREATE POLICY "owner_update_jobseeker_profiles" ON "jobseeker_profiles"
    FOR UPDATE TO authenticated
    USING (auth.uid()::text = "user_id"::text)
    WITH CHECK (auth.uid()::text = "user_id"::text);

CREATE POLICY "owner_delete_jobseeker_profiles" ON "jobseeker_profiles"
    FOR DELETE TO authenticated
    USING (auth.uid()::text = "user_id"::text);

-- -----------------------------------------------------------------------------
-- Table: jobseeker_education
-- -----------------------------------------------------------------------------
ALTER TABLE IF EXISTS "jobseeker_education" ENABLE ROW LEVEL SECURITY;
ALTER TABLE IF EXISTS "jobseeker_education" FORCE ROW LEVEL SECURITY;

CREATE POLICY "admin_full_access_jobseeker_education" ON "jobseeker_education"
    FOR ALL TO authenticated
    USING ((current_setting('request.jwt.claims', true)::jsonb ->> 'role') IN ('admin', 'super_admin'))
    WITH CHECK ((current_setting('request.jwt.claims', true)::jsonb ->> 'role') IN ('admin', 'super_admin'));

CREATE POLICY "owner_select_jobseeker_education" ON "jobseeker_education"
    FOR SELECT TO authenticated
    USING (auth.uid()::text = "user_id"::text);

CREATE POLICY "owner_insert_jobseeker_education" ON "jobseeker_education"
    FOR INSERT TO authenticated
    WITH CHECK (auth.uid()::text = "user_id"::text);

CREATE POLICY "owner_update_jobseeker_education" ON "jobseeker_education"
    FOR UPDATE TO authenticated
    USING (auth.uid()::text = "user_id"::text)
    WITH CHECK (auth.uid()::text = "user_id"::text);

CREATE POLICY "owner_delete_jobseeker_education" ON "jobseeker_education"
    FOR DELETE TO authenticated
    USING (auth.uid()::text = "user_id"::text);

-- -----------------------------------------------------------------------------
-- Table: jobseeker_experience
-- -----------------------------------------------------------------------------
ALTER TABLE IF EXISTS "jobseeker_experience" ENABLE ROW LEVEL SECURITY;
ALTER TABLE IF EXISTS "jobseeker_experience" FORCE ROW LEVEL SECURITY;

CREATE POLICY "admin_full_access_jobseeker_experience" ON "jobseeker_experience"
    FOR ALL TO authenticated
    USING ((current_setting('request.jwt.claims', true)::jsonb ->> 'role') IN ('admin', 'super_admin'))
    WITH CHECK ((current_setting('request.jwt.claims', true)::jsonb ->> 'role') IN ('admin', 'super_admin'));

CREATE POLICY "owner_select_jobseeker_experience" ON "jobseeker_experience"
    FOR SELECT TO authenticated
    USING (auth.uid()::text = "user_id"::text);

CREATE POLICY "owner_insert_jobseeker_experience" ON "jobseeker_experience"
    FOR INSERT TO authenticated
    WITH CHECK (auth.uid()::text = "user_id"::text);

CREATE POLICY "owner_update_jobseeker_experience" ON "jobseeker_experience"
    FOR UPDATE TO authenticated
    USING (auth.uid()::text = "user_id"::text)
    WITH CHECK (auth.uid()::text = "user_id"::text);

CREATE POLICY "owner_delete_jobseeker_experience" ON "jobseeker_experience"
    FOR DELETE TO authenticated
    USING (auth.uid()::text = "user_id"::text);

-- -----------------------------------------------------------------------------
-- Table: jobseeker_projects
-- -----------------------------------------------------------------------------
ALTER TABLE IF EXISTS "jobseeker_projects" ENABLE ROW LEVEL SECURITY;
ALTER TABLE IF EXISTS "jobseeker_projects" FORCE ROW LEVEL SECURITY;

CREATE POLICY "admin_full_access_jobseeker_projects" ON "jobseeker_projects"
    FOR ALL TO authenticated
    USING ((current_setting('request.jwt.claims', true)::jsonb ->> 'role') IN ('admin', 'super_admin'))
    WITH CHECK ((current_setting('request.jwt.claims', true)::jsonb ->> 'role') IN ('admin', 'super_admin'));

CREATE POLICY "owner_select_jobseeker_projects" ON "jobseeker_projects"
    FOR SELECT TO authenticated
    USING (auth.uid()::text = "user_id"::text);

CREATE POLICY "owner_insert_jobseeker_projects" ON "jobseeker_projects"
    FOR INSERT TO authenticated
    WITH CHECK (auth.uid()::text = "user_id"::text);

CREATE POLICY "owner_update_jobseeker_projects" ON "jobseeker_projects"
    FOR UPDATE TO authenticated
    USING (auth.uid()::text = "user_id"::text)
    WITH CHECK (auth.uid()::text = "user_id"::text);

CREATE POLICY "owner_delete_jobseeker_projects" ON "jobseeker_projects"
    FOR DELETE TO authenticated
    USING (auth.uid()::text = "user_id"::text);

-- -----------------------------------------------------------------------------
-- Table: jobseeker_certifications
-- -----------------------------------------------------------------------------
ALTER TABLE IF EXISTS "jobseeker_certifications" ENABLE ROW LEVEL SECURITY;
ALTER TABLE IF EXISTS "jobseeker_certifications" FORCE ROW LEVEL SECURITY;

CREATE POLICY "admin_full_access_jobseeker_certifications" ON "jobseeker_certifications"
    FOR ALL TO authenticated
    USING ((current_setting('request.jwt.claims', true)::jsonb ->> 'role') IN ('admin', 'super_admin'))
    WITH CHECK ((current_setting('request.jwt.claims', true)::jsonb ->> 'role') IN ('admin', 'super_admin'));

CREATE POLICY "owner_select_jobseeker_certifications" ON "jobseeker_certifications"
    FOR SELECT TO authenticated
    USING (auth.uid()::text = "user_id"::text);

CREATE POLICY "owner_insert_jobseeker_certifications" ON "jobseeker_certifications"
    FOR INSERT TO authenticated
    WITH CHECK (auth.uid()::text = "user_id"::text);

CREATE POLICY "owner_update_jobseeker_certifications" ON "jobseeker_certifications"
    FOR UPDATE TO authenticated
    USING (auth.uid()::text = "user_id"::text)
    WITH CHECK (auth.uid()::text = "user_id"::text);

CREATE POLICY "owner_delete_jobseeker_certifications" ON "jobseeker_certifications"
    FOR DELETE TO authenticated
    USING (auth.uid()::text = "user_id"::text);

-- -----------------------------------------------------------------------------
-- Table: jobseeker_languages
-- -----------------------------------------------------------------------------
ALTER TABLE IF EXISTS "jobseeker_languages" ENABLE ROW LEVEL SECURITY;
ALTER TABLE IF EXISTS "jobseeker_languages" FORCE ROW LEVEL SECURITY;

CREATE POLICY "admin_full_access_jobseeker_languages" ON "jobseeker_languages"
    FOR ALL TO authenticated
    USING ((current_setting('request.jwt.claims', true)::jsonb ->> 'role') IN ('admin', 'super_admin'))
    WITH CHECK ((current_setting('request.jwt.claims', true)::jsonb ->> 'role') IN ('admin', 'super_admin'));

CREATE POLICY "owner_select_jobseeker_languages" ON "jobseeker_languages"
    FOR SELECT TO authenticated
    USING (auth.uid()::text = "user_id"::text);

CREATE POLICY "owner_insert_jobseeker_languages" ON "jobseeker_languages"
    FOR INSERT TO authenticated
    WITH CHECK (auth.uid()::text = "user_id"::text);

CREATE POLICY "owner_update_jobseeker_languages" ON "jobseeker_languages"
    FOR UPDATE TO authenticated
    USING (auth.uid()::text = "user_id"::text)
    WITH CHECK (auth.uid()::text = "user_id"::text);

CREATE POLICY "owner_delete_jobseeker_languages" ON "jobseeker_languages"
    FOR DELETE TO authenticated
    USING (auth.uid()::text = "user_id"::text);

-- -----------------------------------------------------------------------------
-- Table: jobseeker_achievements
-- -----------------------------------------------------------------------------
ALTER TABLE IF EXISTS "jobseeker_achievements" ENABLE ROW LEVEL SECURITY;
ALTER TABLE IF EXISTS "jobseeker_achievements" FORCE ROW LEVEL SECURITY;

CREATE POLICY "admin_full_access_jobseeker_achievements" ON "jobseeker_achievements"
    FOR ALL TO authenticated
    USING ((current_setting('request.jwt.claims', true)::jsonb ->> 'role') IN ('admin', 'super_admin'))
    WITH CHECK ((current_setting('request.jwt.claims', true)::jsonb ->> 'role') IN ('admin', 'super_admin'));

CREATE POLICY "owner_select_jobseeker_achievements" ON "jobseeker_achievements"
    FOR SELECT TO authenticated
    USING (auth.uid()::text = "user_id"::text);

CREATE POLICY "owner_insert_jobseeker_achievements" ON "jobseeker_achievements"
    FOR INSERT TO authenticated
    WITH CHECK (auth.uid()::text = "user_id"::text);

CREATE POLICY "owner_update_jobseeker_achievements" ON "jobseeker_achievements"
    FOR UPDATE TO authenticated
    USING (auth.uid()::text = "user_id"::text)
    WITH CHECK (auth.uid()::text = "user_id"::text);

CREATE POLICY "owner_delete_jobseeker_achievements" ON "jobseeker_achievements"
    FOR DELETE TO authenticated
    USING (auth.uid()::text = "user_id"::text);

-- -----------------------------------------------------------------------------
-- Table: jobseeker_skills
-- -----------------------------------------------------------------------------
ALTER TABLE IF EXISTS "jobseeker_skills" ENABLE ROW LEVEL SECURITY;
ALTER TABLE IF EXISTS "jobseeker_skills" FORCE ROW LEVEL SECURITY;

CREATE POLICY "admin_full_access_jobseeker_skills" ON "jobseeker_skills"
    FOR ALL TO authenticated
    USING ((current_setting('request.jwt.claims', true)::jsonb ->> 'role') IN ('admin', 'super_admin'))
    WITH CHECK ((current_setting('request.jwt.claims', true)::jsonb ->> 'role') IN ('admin', 'super_admin'));

CREATE POLICY "owner_select_jobseeker_skills" ON "jobseeker_skills"
    FOR SELECT TO authenticated
    USING (auth.uid()::text = "user_id"::text);

CREATE POLICY "owner_insert_jobseeker_skills" ON "jobseeker_skills"
    FOR INSERT TO authenticated
    WITH CHECK (auth.uid()::text = "user_id"::text);

CREATE POLICY "owner_update_jobseeker_skills" ON "jobseeker_skills"
    FOR UPDATE TO authenticated
    USING (auth.uid()::text = "user_id"::text)
    WITH CHECK (auth.uid()::text = "user_id"::text);

CREATE POLICY "owner_delete_jobseeker_skills" ON "jobseeker_skills"
    FOR DELETE TO authenticated
    USING (auth.uid()::text = "user_id"::text);

-- -----------------------------------------------------------------------------
-- Table: jobseeker_preferred_categories
-- -----------------------------------------------------------------------------
ALTER TABLE IF EXISTS "jobseeker_preferred_categories" ENABLE ROW LEVEL SECURITY;
ALTER TABLE IF EXISTS "jobseeker_preferred_categories" FORCE ROW LEVEL SECURITY;

CREATE POLICY "admin_full_access_jobseeker_preferred_categories" ON "jobseeker_preferred_categories"
    FOR ALL TO authenticated
    USING ((current_setting('request.jwt.claims', true)::jsonb ->> 'role') IN ('admin', 'super_admin'))
    WITH CHECK ((current_setting('request.jwt.claims', true)::jsonb ->> 'role') IN ('admin', 'super_admin'));

CREATE POLICY "owner_select_jobseeker_preferred_categories" ON "jobseeker_preferred_categories"
    FOR SELECT TO authenticated
    USING (auth.uid()::text = "user_id"::text);

CREATE POLICY "owner_insert_jobseeker_preferred_categories" ON "jobseeker_preferred_categories"
    FOR INSERT TO authenticated
    WITH CHECK (auth.uid()::text = "user_id"::text);

CREATE POLICY "owner_update_jobseeker_preferred_categories" ON "jobseeker_preferred_categories"
    FOR UPDATE TO authenticated
    USING (auth.uid()::text = "user_id"::text)
    WITH CHECK (auth.uid()::text = "user_id"::text);

CREATE POLICY "owner_delete_jobseeker_preferred_categories" ON "jobseeker_preferred_categories"
    FOR DELETE TO authenticated
    USING (auth.uid()::text = "user_id"::text);

-- -----------------------------------------------------------------------------
-- Table: user_resumes
-- -----------------------------------------------------------------------------
ALTER TABLE IF EXISTS "user_resumes" ENABLE ROW LEVEL SECURITY;
ALTER TABLE IF EXISTS "user_resumes" FORCE ROW LEVEL SECURITY;

CREATE POLICY "admin_full_access_user_resumes" ON "user_resumes"
    FOR ALL TO authenticated
    USING ((current_setting('request.jwt.claims', true)::jsonb ->> 'role') IN ('admin', 'super_admin'))
    WITH CHECK ((current_setting('request.jwt.claims', true)::jsonb ->> 'role') IN ('admin', 'super_admin'));

CREATE POLICY "owner_select_user_resumes" ON "user_resumes"
    FOR SELECT TO authenticated
    USING (auth.uid()::text = "user_id"::text);

CREATE POLICY "owner_insert_user_resumes" ON "user_resumes"
    FOR INSERT TO authenticated
    WITH CHECK (auth.uid()::text = "user_id"::text);

CREATE POLICY "owner_update_user_resumes" ON "user_resumes"
    FOR UPDATE TO authenticated
    USING (auth.uid()::text = "user_id"::text)
    WITH CHECK (auth.uid()::text = "user_id"::text);

CREATE POLICY "owner_delete_user_resumes" ON "user_resumes"
    FOR DELETE TO authenticated
    USING (auth.uid()::text = "user_id"::text);

-- -----------------------------------------------------------------------------
-- Table: resume_parse_jobs
-- -----------------------------------------------------------------------------
ALTER TABLE IF EXISTS "resume_parse_jobs" ENABLE ROW LEVEL SECURITY;
ALTER TABLE IF EXISTS "resume_parse_jobs" FORCE ROW LEVEL SECURITY;

CREATE POLICY "admin_full_access_resume_parse_jobs" ON "resume_parse_jobs"
    FOR ALL TO authenticated
    USING ((current_setting('request.jwt.claims', true)::jsonb ->> 'role') IN ('admin', 'super_admin'))
    WITH CHECK ((current_setting('request.jwt.claims', true)::jsonb ->> 'role') IN ('admin', 'super_admin'));

CREATE POLICY "owner_select_resume_parse_jobs" ON "resume_parse_jobs"
    FOR SELECT TO authenticated
    USING (auth.uid()::text = "user_id"::text);

CREATE POLICY "owner_insert_resume_parse_jobs" ON "resume_parse_jobs"
    FOR INSERT TO authenticated
    WITH CHECK (auth.uid()::text = "user_id"::text);

CREATE POLICY "owner_update_resume_parse_jobs" ON "resume_parse_jobs"
    FOR UPDATE TO authenticated
    USING (auth.uid()::text = "user_id"::text)
    WITH CHECK (auth.uid()::text = "user_id"::text);

CREATE POLICY "owner_delete_resume_parse_jobs" ON "resume_parse_jobs"
    FOR DELETE TO authenticated
    USING (auth.uid()::text = "user_id"::text);

-- -----------------------------------------------------------------------------
-- Table: saved_jobs
-- -----------------------------------------------------------------------------
ALTER TABLE IF EXISTS "saved_jobs" ENABLE ROW LEVEL SECURITY;
ALTER TABLE IF EXISTS "saved_jobs" FORCE ROW LEVEL SECURITY;

CREATE POLICY "admin_full_access_saved_jobs" ON "saved_jobs"
    FOR ALL TO authenticated
    USING ((current_setting('request.jwt.claims', true)::jsonb ->> 'role') IN ('admin', 'super_admin'))
    WITH CHECK ((current_setting('request.jwt.claims', true)::jsonb ->> 'role') IN ('admin', 'super_admin'));

CREATE POLICY "owner_select_saved_jobs" ON "saved_jobs"
    FOR SELECT TO authenticated
    USING (auth.uid()::text = "user_id"::text);

CREATE POLICY "owner_insert_saved_jobs" ON "saved_jobs"
    FOR INSERT TO authenticated
    WITH CHECK (auth.uid()::text = "user_id"::text);

CREATE POLICY "owner_update_saved_jobs" ON "saved_jobs"
    FOR UPDATE TO authenticated
    USING (auth.uid()::text = "user_id"::text)
    WITH CHECK (auth.uid()::text = "user_id"::text);

CREATE POLICY "owner_delete_saved_jobs" ON "saved_jobs"
    FOR DELETE TO authenticated
    USING (auth.uid()::text = "user_id"::text);

-- -----------------------------------------------------------------------------
-- Table: job_alerts
-- -----------------------------------------------------------------------------
ALTER TABLE IF EXISTS "job_alerts" ENABLE ROW LEVEL SECURITY;
ALTER TABLE IF EXISTS "job_alerts" FORCE ROW LEVEL SECURITY;

CREATE POLICY "admin_full_access_job_alerts" ON "job_alerts"
    FOR ALL TO authenticated
    USING ((current_setting('request.jwt.claims', true)::jsonb ->> 'role') IN ('admin', 'super_admin'))
    WITH CHECK ((current_setting('request.jwt.claims', true)::jsonb ->> 'role') IN ('admin', 'super_admin'));

CREATE POLICY "owner_select_job_alerts" ON "job_alerts"
    FOR SELECT TO authenticated
    USING (auth.uid()::text = "user_id"::text);

CREATE POLICY "owner_insert_job_alerts" ON "job_alerts"
    FOR INSERT TO authenticated
    WITH CHECK (auth.uid()::text = "user_id"::text);

CREATE POLICY "owner_update_job_alerts" ON "job_alerts"
    FOR UPDATE TO authenticated
    USING (auth.uid()::text = "user_id"::text)
    WITH CHECK (auth.uid()::text = "user_id"::text);

CREATE POLICY "owner_delete_job_alerts" ON "job_alerts"
    FOR DELETE TO authenticated
    USING (auth.uid()::text = "user_id"::text);

-- -----------------------------------------------------------------------------
-- Table: blocked_companies
-- -----------------------------------------------------------------------------
ALTER TABLE IF EXISTS "blocked_companies" ENABLE ROW LEVEL SECURITY;
ALTER TABLE IF EXISTS "blocked_companies" FORCE ROW LEVEL SECURITY;

CREATE POLICY "admin_full_access_blocked_companies" ON "blocked_companies"
    FOR ALL TO authenticated
    USING ((current_setting('request.jwt.claims', true)::jsonb ->> 'role') IN ('admin', 'super_admin'))
    WITH CHECK ((current_setting('request.jwt.claims', true)::jsonb ->> 'role') IN ('admin', 'super_admin'));

CREATE POLICY "owner_select_blocked_companies" ON "blocked_companies"
    FOR SELECT TO authenticated
    USING (auth.uid()::text = "seeker_id"::text);

CREATE POLICY "owner_insert_blocked_companies" ON "blocked_companies"
    FOR INSERT TO authenticated
    WITH CHECK (auth.uid()::text = "seeker_id"::text);

CREATE POLICY "owner_update_blocked_companies" ON "blocked_companies"
    FOR UPDATE TO authenticated
    USING (auth.uid()::text = "seeker_id"::text)
    WITH CHECK (auth.uid()::text = "seeker_id"::text);

CREATE POLICY "owner_delete_blocked_companies" ON "blocked_companies"
    FOR DELETE TO authenticated
    USING (auth.uid()::text = "seeker_id"::text);

-- -----------------------------------------------------------------------------
-- Table: profile_views
-- -----------------------------------------------------------------------------
ALTER TABLE IF EXISTS "profile_views" ENABLE ROW LEVEL SECURITY;
ALTER TABLE IF EXISTS "profile_views" FORCE ROW LEVEL SECURITY;

CREATE POLICY "admin_full_access_profile_views" ON "profile_views"
    FOR ALL TO authenticated
    USING ((current_setting('request.jwt.claims', true)::jsonb ->> 'role') IN ('admin', 'super_admin'))
    WITH CHECK ((current_setting('request.jwt.claims', true)::jsonb ->> 'role') IN ('admin', 'super_admin'));

CREATE POLICY "owner_select_profile_views" ON "profile_views"
    FOR SELECT TO authenticated
    USING (auth.uid()::text = "jobseeker_id"::text);

CREATE POLICY "owner_insert_profile_views" ON "profile_views"
    FOR INSERT TO authenticated
    WITH CHECK (auth.uid()::text = "jobseeker_id"::text);

CREATE POLICY "owner_update_profile_views" ON "profile_views"
    FOR UPDATE TO authenticated
    USING (auth.uid()::text = "jobseeker_id"::text)
    WITH CHECK (auth.uid()::text = "jobseeker_id"::text);

CREATE POLICY "owner_delete_profile_views" ON "profile_views"
    FOR DELETE TO authenticated
    USING (auth.uid()::text = "jobseeker_id"::text);

-- -----------------------------------------------------------------------------
-- Table: recruiter_profiles
-- -----------------------------------------------------------------------------
ALTER TABLE IF EXISTS "recruiter_profiles" ENABLE ROW LEVEL SECURITY;
ALTER TABLE IF EXISTS "recruiter_profiles" FORCE ROW LEVEL SECURITY;

CREATE POLICY "admin_full_access_recruiter_profiles" ON "recruiter_profiles"
    FOR ALL TO authenticated
    USING ((current_setting('request.jwt.claims', true)::jsonb ->> 'role') IN ('admin', 'super_admin'))
    WITH CHECK ((current_setting('request.jwt.claims', true)::jsonb ->> 'role') IN ('admin', 'super_admin'));

CREATE POLICY "owner_select_recruiter_profiles" ON "recruiter_profiles"
    FOR SELECT TO authenticated
    USING (auth.uid()::text = "user_id"::text);

CREATE POLICY "owner_insert_recruiter_profiles" ON "recruiter_profiles"
    FOR INSERT TO authenticated
    WITH CHECK (auth.uid()::text = "user_id"::text);

CREATE POLICY "owner_update_recruiter_profiles" ON "recruiter_profiles"
    FOR UPDATE TO authenticated
    USING (auth.uid()::text = "user_id"::text)
    WITH CHECK (auth.uid()::text = "user_id"::text);

CREATE POLICY "owner_delete_recruiter_profiles" ON "recruiter_profiles"
    FOR DELETE TO authenticated
    USING (auth.uid()::text = "user_id"::text);

CREATE POLICY "tenant_all_recruiter_profiles" ON "recruiter_profiles"
    FOR ALL TO authenticated
    USING ((current_setting('request.jwt.claims', true)::jsonb ->> 'company_id')::text = "company_id"::text)
    WITH CHECK ((current_setting('request.jwt.claims', true)::jsonb ->> 'company_id')::text = "company_id"::text);

-- -----------------------------------------------------------------------------
-- Table: companies
-- -----------------------------------------------------------------------------
ALTER TABLE IF EXISTS "companies" ENABLE ROW LEVEL SECURITY;
ALTER TABLE IF EXISTS "companies" FORCE ROW LEVEL SECURITY;

CREATE POLICY "admin_full_access_companies" ON "companies"
    FOR ALL TO authenticated
    USING ((current_setting('request.jwt.claims', true)::jsonb ->> 'role') IN ('admin', 'super_admin'))
    WITH CHECK ((current_setting('request.jwt.claims', true)::jsonb ->> 'role') IN ('admin', 'super_admin'));

CREATE POLICY "public_read_companies" ON "companies"
    FOR SELECT TO anon, authenticated
    USING (is_active = true);

CREATE POLICY "owner_select_companies" ON "companies"
    FOR SELECT TO authenticated
    USING (auth.uid()::text = "user_id"::text);

CREATE POLICY "owner_insert_companies" ON "companies"
    FOR INSERT TO authenticated
    WITH CHECK (auth.uid()::text = "user_id"::text);

CREATE POLICY "owner_update_companies" ON "companies"
    FOR UPDATE TO authenticated
    USING (auth.uid()::text = "user_id"::text)
    WITH CHECK (auth.uid()::text = "user_id"::text);

CREATE POLICY "owner_delete_companies" ON "companies"
    FOR DELETE TO authenticated
    USING (auth.uid()::text = "user_id"::text);

CREATE POLICY "tenant_all_companies" ON "companies"
    FOR ALL TO authenticated
    USING ((current_setting('request.jwt.claims', true)::jsonb ->> 'company_id')::text = "id"::text)
    WITH CHECK ((current_setting('request.jwt.claims', true)::jsonb ->> 'company_id')::text = "id"::text);

-- -----------------------------------------------------------------------------
-- Table: company_reviews
-- -----------------------------------------------------------------------------
ALTER TABLE IF EXISTS "company_reviews" ENABLE ROW LEVEL SECURITY;
ALTER TABLE IF EXISTS "company_reviews" FORCE ROW LEVEL SECURITY;

CREATE POLICY "admin_full_access_company_reviews" ON "company_reviews"
    FOR ALL TO authenticated
    USING ((current_setting('request.jwt.claims', true)::jsonb ->> 'role') IN ('admin', 'super_admin'))
    WITH CHECK ((current_setting('request.jwt.claims', true)::jsonb ->> 'role') IN ('admin', 'super_admin'));

CREATE POLICY "public_read_company_reviews" ON "company_reviews"
    FOR SELECT TO anon, authenticated
    USING (true);

CREATE POLICY "owner_select_company_reviews" ON "company_reviews"
    FOR SELECT TO authenticated
    USING (auth.uid()::text = "user_id"::text);

CREATE POLICY "owner_insert_company_reviews" ON "company_reviews"
    FOR INSERT TO authenticated
    WITH CHECK (auth.uid()::text = "user_id"::text);

CREATE POLICY "owner_update_company_reviews" ON "company_reviews"
    FOR UPDATE TO authenticated
    USING (auth.uid()::text = "user_id"::text)
    WITH CHECK (auth.uid()::text = "user_id"::text);

CREATE POLICY "owner_delete_company_reviews" ON "company_reviews"
    FOR DELETE TO authenticated
    USING (auth.uid()::text = "user_id"::text);

CREATE POLICY "tenant_all_company_reviews" ON "company_reviews"
    FOR ALL TO authenticated
    USING ((current_setting('request.jwt.claims', true)::jsonb ->> 'company_id')::text = "company_id"::text)
    WITH CHECK ((current_setting('request.jwt.claims', true)::jsonb ->> 'company_id')::text = "company_id"::text);

-- -----------------------------------------------------------------------------
-- Table: career_portals
-- -----------------------------------------------------------------------------
ALTER TABLE IF EXISTS "career_portals" ENABLE ROW LEVEL SECURITY;
ALTER TABLE IF EXISTS "career_portals" FORCE ROW LEVEL SECURITY;

CREATE POLICY "admin_full_access_career_portals" ON "career_portals"
    FOR ALL TO authenticated
    USING ((current_setting('request.jwt.claims', true)::jsonb ->> 'role') IN ('admin', 'super_admin'))
    WITH CHECK ((current_setting('request.jwt.claims', true)::jsonb ->> 'role') IN ('admin', 'super_admin'));

CREATE POLICY "public_read_career_portals" ON "career_portals"
    FOR SELECT TO anon, authenticated
    USING (true);

CREATE POLICY "tenant_all_career_portals" ON "career_portals"
    FOR ALL TO authenticated
    USING ((current_setting('request.jwt.claims', true)::jsonb ->> 'company_id')::text = "company_id"::text)
    WITH CHECK ((current_setting('request.jwt.claims', true)::jsonb ->> 'company_id')::text = "company_id"::text);

-- -----------------------------------------------------------------------------
-- Table: jobs
-- -----------------------------------------------------------------------------
ALTER TABLE IF EXISTS "jobs" ENABLE ROW LEVEL SECURITY;
ALTER TABLE IF EXISTS "jobs" FORCE ROW LEVEL SECURITY;

CREATE POLICY "admin_full_access_jobs" ON "jobs"
    FOR ALL TO authenticated
    USING ((current_setting('request.jwt.claims', true)::jsonb ->> 'role') IN ('admin', 'super_admin'))
    WITH CHECK ((current_setting('request.jwt.claims', true)::jsonb ->> 'role') IN ('admin', 'super_admin'));

CREATE POLICY "public_read_jobs" ON "jobs"
    FOR SELECT TO anon, authenticated
    USING (status = 'active' AND (deadline IS NULL OR deadline >= CURRENT_DATE));

CREATE POLICY "owner_select_jobs" ON "jobs"
    FOR SELECT TO authenticated
    USING (auth.uid()::text = "recruiter_id"::text);

CREATE POLICY "owner_insert_jobs" ON "jobs"
    FOR INSERT TO authenticated
    WITH CHECK (auth.uid()::text = "recruiter_id"::text);

CREATE POLICY "owner_update_jobs" ON "jobs"
    FOR UPDATE TO authenticated
    USING (auth.uid()::text = "recruiter_id"::text)
    WITH CHECK (auth.uid()::text = "recruiter_id"::text);

CREATE POLICY "owner_delete_jobs" ON "jobs"
    FOR DELETE TO authenticated
    USING (auth.uid()::text = "recruiter_id"::text);

CREATE POLICY "tenant_all_jobs" ON "jobs"
    FOR ALL TO authenticated
    USING ((current_setting('request.jwt.claims', true)::jsonb ->> 'company_id')::text = "company_id"::text)
    WITH CHECK ((current_setting('request.jwt.claims', true)::jsonb ->> 'company_id')::text = "company_id"::text);

-- -----------------------------------------------------------------------------
-- Table: job_applications
-- -----------------------------------------------------------------------------
ALTER TABLE IF EXISTS "job_applications" ENABLE ROW LEVEL SECURITY;
ALTER TABLE IF EXISTS "job_applications" FORCE ROW LEVEL SECURITY;

CREATE POLICY "admin_full_access_job_applications" ON "job_applications"
    FOR ALL TO authenticated
    USING ((current_setting('request.jwt.claims', true)::jsonb ->> 'role') IN ('admin', 'super_admin'))
    WITH CHECK ((current_setting('request.jwt.claims', true)::jsonb ->> 'role') IN ('admin', 'super_admin'));

CREATE POLICY "owner_select_job_applications" ON "job_applications"
    FOR SELECT TO authenticated
    USING (auth.uid()::text = "jobseeker_id"::text);

CREATE POLICY "owner_insert_job_applications" ON "job_applications"
    FOR INSERT TO authenticated
    WITH CHECK (auth.uid()::text = "jobseeker_id"::text);

CREATE POLICY "owner_update_job_applications" ON "job_applications"
    FOR UPDATE TO authenticated
    USING (auth.uid()::text = "jobseeker_id"::text)
    WITH CHECK (auth.uid()::text = "jobseeker_id"::text);

CREATE POLICY "owner_delete_job_applications" ON "job_applications"
    FOR DELETE TO authenticated
    USING (auth.uid()::text = "jobseeker_id"::text);

CREATE POLICY "tenant_all_job_applications" ON "job_applications"
    FOR ALL TO authenticated
    USING ((current_setting('request.jwt.claims', true)::jsonb ->> 'company_id')::text = "job_id"::text)
    WITH CHECK ((current_setting('request.jwt.claims', true)::jsonb ->> 'company_id')::text = "job_id"::text);

-- -----------------------------------------------------------------------------
-- Table: application_status_history
-- -----------------------------------------------------------------------------
ALTER TABLE IF EXISTS "application_status_history" ENABLE ROW LEVEL SECURITY;
ALTER TABLE IF EXISTS "application_status_history" FORCE ROW LEVEL SECURITY;

CREATE POLICY "admin_full_access_application_status_history" ON "application_status_history"
    FOR ALL TO authenticated
    USING ((current_setting('request.jwt.claims', true)::jsonb ->> 'role') IN ('admin', 'super_admin'))
    WITH CHECK ((current_setting('request.jwt.claims', true)::jsonb ->> 'role') IN ('admin', 'super_admin'));

CREATE POLICY "tenant_all_application_status_history" ON "application_status_history"
    FOR ALL TO authenticated
    USING ((current_setting('request.jwt.claims', true)::jsonb ->> 'company_id')::text = "application_id"::text)
    WITH CHECK ((current_setting('request.jwt.claims', true)::jsonb ->> 'company_id')::text = "application_id"::text);

-- -----------------------------------------------------------------------------
-- Table: application_answers
-- -----------------------------------------------------------------------------
ALTER TABLE IF EXISTS "application_answers" ENABLE ROW LEVEL SECURITY;
ALTER TABLE IF EXISTS "application_answers" FORCE ROW LEVEL SECURITY;

CREATE POLICY "admin_full_access_application_answers" ON "application_answers"
    FOR ALL TO authenticated
    USING ((current_setting('request.jwt.claims', true)::jsonb ->> 'role') IN ('admin', 'super_admin'))
    WITH CHECK ((current_setting('request.jwt.claims', true)::jsonb ->> 'role') IN ('admin', 'super_admin'));

CREATE POLICY "tenant_all_application_answers" ON "application_answers"
    FOR ALL TO authenticated
    USING ((current_setting('request.jwt.claims', true)::jsonb ->> 'company_id')::text = "application_id"::text)
    WITH CHECK ((current_setting('request.jwt.claims', true)::jsonb ->> 'company_id')::text = "application_id"::text);

-- -----------------------------------------------------------------------------
-- Table: job_questions
-- -----------------------------------------------------------------------------
ALTER TABLE IF EXISTS "job_questions" ENABLE ROW LEVEL SECURITY;
ALTER TABLE IF EXISTS "job_questions" FORCE ROW LEVEL SECURITY;

CREATE POLICY "admin_full_access_job_questions" ON "job_questions"
    FOR ALL TO authenticated
    USING ((current_setting('request.jwt.claims', true)::jsonb ->> 'role') IN ('admin', 'super_admin'))
    WITH CHECK ((current_setting('request.jwt.claims', true)::jsonb ->> 'role') IN ('admin', 'super_admin'));

CREATE POLICY "public_read_job_questions" ON "job_questions"
    FOR SELECT TO anon, authenticated
    USING (true);

CREATE POLICY "tenant_all_job_questions" ON "job_questions"
    FOR ALL TO authenticated
    USING ((current_setting('request.jwt.claims', true)::jsonb ->> 'company_id')::text = "job_id"::text)
    WITH CHECK ((current_setting('request.jwt.claims', true)::jsonb ->> 'company_id')::text = "job_id"::text);

-- -----------------------------------------------------------------------------
-- Table: screening_questions
-- -----------------------------------------------------------------------------
ALTER TABLE IF EXISTS "screening_questions" ENABLE ROW LEVEL SECURITY;
ALTER TABLE IF EXISTS "screening_questions" FORCE ROW LEVEL SECURITY;

CREATE POLICY "admin_full_access_screening_questions" ON "screening_questions"
    FOR ALL TO authenticated
    USING ((current_setting('request.jwt.claims', true)::jsonb ->> 'role') IN ('admin', 'super_admin'))
    WITH CHECK ((current_setting('request.jwt.claims', true)::jsonb ->> 'role') IN ('admin', 'super_admin'));

CREATE POLICY "tenant_all_screening_questions" ON "screening_questions"
    FOR ALL TO authenticated
    USING ((current_setting('request.jwt.claims', true)::jsonb ->> 'company_id')::text = "company_id"::text)
    WITH CHECK ((current_setting('request.jwt.claims', true)::jsonb ->> 'company_id')::text = "company_id"::text);

-- -----------------------------------------------------------------------------
-- Table: screening_answers
-- -----------------------------------------------------------------------------
ALTER TABLE IF EXISTS "screening_answers" ENABLE ROW LEVEL SECURITY;
ALTER TABLE IF EXISTS "screening_answers" FORCE ROW LEVEL SECURITY;

CREATE POLICY "admin_full_access_screening_answers" ON "screening_answers"
    FOR ALL TO authenticated
    USING ((current_setting('request.jwt.claims', true)::jsonb ->> 'role') IN ('admin', 'super_admin'))
    WITH CHECK ((current_setting('request.jwt.claims', true)::jsonb ->> 'role') IN ('admin', 'super_admin'));

CREATE POLICY "tenant_all_screening_answers" ON "screening_answers"
    FOR ALL TO authenticated
    USING ((current_setting('request.jwt.claims', true)::jsonb ->> 'company_id')::text = "application_id"::text)
    WITH CHECK ((current_setting('request.jwt.claims', true)::jsonb ->> 'company_id')::text = "application_id"::text);

-- -----------------------------------------------------------------------------
-- Table: hiring_records
-- -----------------------------------------------------------------------------
ALTER TABLE IF EXISTS "hiring_records" ENABLE ROW LEVEL SECURITY;
ALTER TABLE IF EXISTS "hiring_records" FORCE ROW LEVEL SECURITY;

CREATE POLICY "admin_full_access_hiring_records" ON "hiring_records"
    FOR ALL TO authenticated
    USING ((current_setting('request.jwt.claims', true)::jsonb ->> 'role') IN ('admin', 'super_admin'))
    WITH CHECK ((current_setting('request.jwt.claims', true)::jsonb ->> 'role') IN ('admin', 'super_admin'));

CREATE POLICY "owner_select_hiring_records" ON "hiring_records"
    FOR SELECT TO authenticated
    USING (auth.uid()::text = "recruiter_id"::text);

CREATE POLICY "owner_insert_hiring_records" ON "hiring_records"
    FOR INSERT TO authenticated
    WITH CHECK (auth.uid()::text = "recruiter_id"::text);

CREATE POLICY "owner_update_hiring_records" ON "hiring_records"
    FOR UPDATE TO authenticated
    USING (auth.uid()::text = "recruiter_id"::text)
    WITH CHECK (auth.uid()::text = "recruiter_id"::text);

CREATE POLICY "owner_delete_hiring_records" ON "hiring_records"
    FOR DELETE TO authenticated
    USING (auth.uid()::text = "recruiter_id"::text);

CREATE POLICY "tenant_all_hiring_records" ON "hiring_records"
    FOR ALL TO authenticated
    USING ((current_setting('request.jwt.claims', true)::jsonb ->> 'company_id')::text = "company_id"::text)
    WITH CHECK ((current_setting('request.jwt.claims', true)::jsonb ->> 'company_id')::text = "company_id"::text);

-- -----------------------------------------------------------------------------
-- Table: interviews
-- -----------------------------------------------------------------------------
ALTER TABLE IF EXISTS "interviews" ENABLE ROW LEVEL SECURITY;
ALTER TABLE IF EXISTS "interviews" FORCE ROW LEVEL SECURITY;

CREATE POLICY "admin_full_access_interviews" ON "interviews"
    FOR ALL TO authenticated
    USING ((current_setting('request.jwt.claims', true)::jsonb ->> 'role') IN ('admin', 'super_admin'))
    WITH CHECK ((current_setting('request.jwt.claims', true)::jsonb ->> 'role') IN ('admin', 'super_admin'));

CREATE POLICY "owner_select_interviews" ON "interviews"
    FOR SELECT TO authenticated
    USING (auth.uid()::text = "candidate_id"::text);

CREATE POLICY "owner_insert_interviews" ON "interviews"
    FOR INSERT TO authenticated
    WITH CHECK (auth.uid()::text = "candidate_id"::text);

CREATE POLICY "owner_update_interviews" ON "interviews"
    FOR UPDATE TO authenticated
    USING (auth.uid()::text = "candidate_id"::text)
    WITH CHECK (auth.uid()::text = "candidate_id"::text);

CREATE POLICY "owner_delete_interviews" ON "interviews"
    FOR DELETE TO authenticated
    USING (auth.uid()::text = "candidate_id"::text);

CREATE POLICY "tenant_all_interviews" ON "interviews"
    FOR ALL TO authenticated
    USING ((current_setting('request.jwt.claims', true)::jsonb ->> 'company_id')::text = "company_id"::text)
    WITH CHECK ((current_setting('request.jwt.claims', true)::jsonb ->> 'company_id')::text = "company_id"::text);

-- -----------------------------------------------------------------------------
-- Table: interview_schedules
-- -----------------------------------------------------------------------------
ALTER TABLE IF EXISTS "interview_schedules" ENABLE ROW LEVEL SECURITY;
ALTER TABLE IF EXISTS "interview_schedules" FORCE ROW LEVEL SECURITY;

CREATE POLICY "admin_full_access_interview_schedules" ON "interview_schedules"
    FOR ALL TO authenticated
    USING ((current_setting('request.jwt.claims', true)::jsonb ->> 'role') IN ('admin', 'super_admin'))
    WITH CHECK ((current_setting('request.jwt.claims', true)::jsonb ->> 'role') IN ('admin', 'super_admin'));

CREATE POLICY "tenant_all_interview_schedules" ON "interview_schedules"
    FOR ALL TO authenticated
    USING ((current_setting('request.jwt.claims', true)::jsonb ->> 'company_id')::text = "company_id"::text)
    WITH CHECK ((current_setting('request.jwt.claims', true)::jsonb ->> 'company_id')::text = "company_id"::text);

-- -----------------------------------------------------------------------------
-- Table: interview_feedback
-- -----------------------------------------------------------------------------
ALTER TABLE IF EXISTS "interview_feedback" ENABLE ROW LEVEL SECURITY;
ALTER TABLE IF EXISTS "interview_feedback" FORCE ROW LEVEL SECURITY;

CREATE POLICY "admin_full_access_interview_feedback" ON "interview_feedback"
    FOR ALL TO authenticated
    USING ((current_setting('request.jwt.claims', true)::jsonb ->> 'role') IN ('admin', 'super_admin'))
    WITH CHECK ((current_setting('request.jwt.claims', true)::jsonb ->> 'role') IN ('admin', 'super_admin'));

CREATE POLICY "owner_select_interview_feedback" ON "interview_feedback"
    FOR SELECT TO authenticated
    USING (auth.uid()::text = "panelist_user_id"::text);

CREATE POLICY "owner_insert_interview_feedback" ON "interview_feedback"
    FOR INSERT TO authenticated
    WITH CHECK (auth.uid()::text = "panelist_user_id"::text);

CREATE POLICY "owner_update_interview_feedback" ON "interview_feedback"
    FOR UPDATE TO authenticated
    USING (auth.uid()::text = "panelist_user_id"::text)
    WITH CHECK (auth.uid()::text = "panelist_user_id"::text);

CREATE POLICY "owner_delete_interview_feedback" ON "interview_feedback"
    FOR DELETE TO authenticated
    USING (auth.uid()::text = "panelist_user_id"::text);

-- -----------------------------------------------------------------------------
-- Table: interview_panelists
-- -----------------------------------------------------------------------------
ALTER TABLE IF EXISTS "interview_panelists" ENABLE ROW LEVEL SECURITY;
ALTER TABLE IF EXISTS "interview_panelists" FORCE ROW LEVEL SECURITY;

CREATE POLICY "admin_full_access_interview_panelists" ON "interview_panelists"
    FOR ALL TO authenticated
    USING ((current_setting('request.jwt.claims', true)::jsonb ->> 'role') IN ('admin', 'super_admin'))
    WITH CHECK ((current_setting('request.jwt.claims', true)::jsonb ->> 'role') IN ('admin', 'super_admin'));

CREATE POLICY "owner_select_interview_panelists" ON "interview_panelists"
    FOR SELECT TO authenticated
    USING (auth.uid()::text = "user_id"::text);

CREATE POLICY "owner_insert_interview_panelists" ON "interview_panelists"
    FOR INSERT TO authenticated
    WITH CHECK (auth.uid()::text = "user_id"::text);

CREATE POLICY "owner_update_interview_panelists" ON "interview_panelists"
    FOR UPDATE TO authenticated
    USING (auth.uid()::text = "user_id"::text)
    WITH CHECK (auth.uid()::text = "user_id"::text);

CREATE POLICY "owner_delete_interview_panelists" ON "interview_panelists"
    FOR DELETE TO authenticated
    USING (auth.uid()::text = "user_id"::text);

-- -----------------------------------------------------------------------------
-- Table: interview_questions
-- -----------------------------------------------------------------------------
ALTER TABLE IF EXISTS "interview_questions" ENABLE ROW LEVEL SECURITY;
ALTER TABLE IF EXISTS "interview_questions" FORCE ROW LEVEL SECURITY;

CREATE POLICY "admin_full_access_interview_questions" ON "interview_questions"
    FOR ALL TO authenticated
    USING ((current_setting('request.jwt.claims', true)::jsonb ->> 'role') IN ('admin', 'super_admin'))
    WITH CHECK ((current_setting('request.jwt.claims', true)::jsonb ->> 'role') IN ('admin', 'super_admin'));

CREATE POLICY "public_read_interview_questions" ON "interview_questions"
    FOR SELECT TO anon, authenticated
    USING (true);

CREATE POLICY "tenant_all_interview_questions" ON "interview_questions"
    FOR ALL TO authenticated
    USING ((current_setting('request.jwt.claims', true)::jsonb ->> 'company_id')::text = "company_id"::text)
    WITH CHECK ((current_setting('request.jwt.claims', true)::jsonb ->> 'company_id')::text = "company_id"::text);

-- -----------------------------------------------------------------------------
-- Table: interview_question_upvotes
-- -----------------------------------------------------------------------------
ALTER TABLE IF EXISTS "interview_question_upvotes" ENABLE ROW LEVEL SECURITY;
ALTER TABLE IF EXISTS "interview_question_upvotes" FORCE ROW LEVEL SECURITY;

CREATE POLICY "admin_full_access_interview_question_upvotes" ON "interview_question_upvotes"
    FOR ALL TO authenticated
    USING ((current_setting('request.jwt.claims', true)::jsonb ->> 'role') IN ('admin', 'super_admin'))
    WITH CHECK ((current_setting('request.jwt.claims', true)::jsonb ->> 'role') IN ('admin', 'super_admin'));

CREATE POLICY "public_read_interview_question_upvotes" ON "interview_question_upvotes"
    FOR SELECT TO anon, authenticated
    USING (true);

CREATE POLICY "owner_select_interview_question_upvotes" ON "interview_question_upvotes"
    FOR SELECT TO authenticated
    USING (auth.uid()::text = "user_id"::text);

CREATE POLICY "owner_insert_interview_question_upvotes" ON "interview_question_upvotes"
    FOR INSERT TO authenticated
    WITH CHECK (auth.uid()::text = "user_id"::text);

CREATE POLICY "owner_update_interview_question_upvotes" ON "interview_question_upvotes"
    FOR UPDATE TO authenticated
    USING (auth.uid()::text = "user_id"::text)
    WITH CHECK (auth.uid()::text = "user_id"::text);

CREATE POLICY "owner_delete_interview_question_upvotes" ON "interview_question_upvotes"
    FOR DELETE TO authenticated
    USING (auth.uid()::text = "user_id"::text);

-- -----------------------------------------------------------------------------
-- Table: interview_room_participants
-- -----------------------------------------------------------------------------
ALTER TABLE IF EXISTS "interview_room_participants" ENABLE ROW LEVEL SECURITY;
ALTER TABLE IF EXISTS "interview_room_participants" FORCE ROW LEVEL SECURITY;

CREATE POLICY "admin_full_access_interview_room_participants" ON "interview_room_participants"
    FOR ALL TO authenticated
    USING ((current_setting('request.jwt.claims', true)::jsonb ->> 'role') IN ('admin', 'super_admin'))
    WITH CHECK ((current_setting('request.jwt.claims', true)::jsonb ->> 'role') IN ('admin', 'super_admin'));

CREATE POLICY "owner_select_interview_room_participants" ON "interview_room_participants"
    FOR SELECT TO authenticated
    USING (auth.uid()::text = "user_id"::text);

CREATE POLICY "owner_insert_interview_room_participants" ON "interview_room_participants"
    FOR INSERT TO authenticated
    WITH CHECK (auth.uid()::text = "user_id"::text);

CREATE POLICY "owner_update_interview_room_participants" ON "interview_room_participants"
    FOR UPDATE TO authenticated
    USING (auth.uid()::text = "user_id"::text)
    WITH CHECK (auth.uid()::text = "user_id"::text);

CREATE POLICY "owner_delete_interview_room_participants" ON "interview_room_participants"
    FOR DELETE TO authenticated
    USING (auth.uid()::text = "user_id"::text);

-- -----------------------------------------------------------------------------
-- Table: video_interviews
-- -----------------------------------------------------------------------------
ALTER TABLE IF EXISTS "video_interviews" ENABLE ROW LEVEL SECURITY;
ALTER TABLE IF EXISTS "video_interviews" FORCE ROW LEVEL SECURITY;

CREATE POLICY "admin_full_access_video_interviews" ON "video_interviews"
    FOR ALL TO authenticated
    USING ((current_setting('request.jwt.claims', true)::jsonb ->> 'role') IN ('admin', 'super_admin'))
    WITH CHECK ((current_setting('request.jwt.claims', true)::jsonb ->> 'role') IN ('admin', 'super_admin'));

CREATE POLICY "owner_select_video_interviews" ON "video_interviews"
    FOR SELECT TO authenticated
    USING (auth.uid()::text = "applicant_id"::text);

CREATE POLICY "owner_insert_video_interviews" ON "video_interviews"
    FOR INSERT TO authenticated
    WITH CHECK (auth.uid()::text = "applicant_id"::text);

CREATE POLICY "owner_update_video_interviews" ON "video_interviews"
    FOR UPDATE TO authenticated
    USING (auth.uid()::text = "applicant_id"::text)
    WITH CHECK (auth.uid()::text = "applicant_id"::text);

CREATE POLICY "owner_delete_video_interviews" ON "video_interviews"
    FOR DELETE TO authenticated
    USING (auth.uid()::text = "applicant_id"::text);

CREATE POLICY "tenant_all_video_interviews" ON "video_interviews"
    FOR ALL TO authenticated
    USING ((current_setting('request.jwt.claims', true)::jsonb ->> 'company_id')::text = "recruiter_id"::text)
    WITH CHECK ((current_setting('request.jwt.claims', true)::jsonb ->> 'company_id')::text = "recruiter_id"::text);

-- -----------------------------------------------------------------------------
-- Table: conversations
-- -----------------------------------------------------------------------------
ALTER TABLE IF EXISTS "conversations" ENABLE ROW LEVEL SECURITY;
ALTER TABLE IF EXISTS "conversations" FORCE ROW LEVEL SECURITY;

CREATE POLICY "admin_full_access_conversations" ON "conversations"
    FOR ALL TO authenticated
    USING ((current_setting('request.jwt.claims', true)::jsonb ->> 'role') IN ('admin', 'super_admin'))
    WITH CHECK ((current_setting('request.jwt.claims', true)::jsonb ->> 'role') IN ('admin', 'super_admin'));

CREATE POLICY "owner_select_conversations" ON "conversations"
    FOR SELECT TO authenticated
    USING (auth.uid()::text = "seeker_id"::text);

CREATE POLICY "owner_insert_conversations" ON "conversations"
    FOR INSERT TO authenticated
    WITH CHECK (auth.uid()::text = "seeker_id"::text);

CREATE POLICY "owner_update_conversations" ON "conversations"
    FOR UPDATE TO authenticated
    USING (auth.uid()::text = "seeker_id"::text)
    WITH CHECK (auth.uid()::text = "seeker_id"::text);

CREATE POLICY "owner_delete_conversations" ON "conversations"
    FOR DELETE TO authenticated
    USING (auth.uid()::text = "seeker_id"::text);

CREATE POLICY "tenant_all_conversations" ON "conversations"
    FOR ALL TO authenticated
    USING ((current_setting('request.jwt.claims', true)::jsonb ->> 'company_id')::text = "recruiter_id"::text)
    WITH CHECK ((current_setting('request.jwt.claims', true)::jsonb ->> 'company_id')::text = "recruiter_id"::text);

-- -----------------------------------------------------------------------------
-- Table: messages
-- -----------------------------------------------------------------------------
ALTER TABLE IF EXISTS "messages" ENABLE ROW LEVEL SECURITY;
ALTER TABLE IF EXISTS "messages" FORCE ROW LEVEL SECURITY;

CREATE POLICY "admin_full_access_messages" ON "messages"
    FOR ALL TO authenticated
    USING ((current_setting('request.jwt.claims', true)::jsonb ->> 'role') IN ('admin', 'super_admin'))
    WITH CHECK ((current_setting('request.jwt.claims', true)::jsonb ->> 'role') IN ('admin', 'super_admin'));

CREATE POLICY "owner_select_messages" ON "messages"
    FOR SELECT TO authenticated
    USING (auth.uid()::text = "sender_id"::text);

CREATE POLICY "owner_insert_messages" ON "messages"
    FOR INSERT TO authenticated
    WITH CHECK (auth.uid()::text = "sender_id"::text);

CREATE POLICY "owner_update_messages" ON "messages"
    FOR UPDATE TO authenticated
    USING (auth.uid()::text = "sender_id"::text)
    WITH CHECK (auth.uid()::text = "sender_id"::text);

CREATE POLICY "owner_delete_messages" ON "messages"
    FOR DELETE TO authenticated
    USING (auth.uid()::text = "sender_id"::text);

CREATE POLICY "tenant_all_messages" ON "messages"
    FOR ALL TO authenticated
    USING ((current_setting('request.jwt.claims', true)::jsonb ->> 'company_id')::text = "conversation_id"::text)
    WITH CHECK ((current_setting('request.jwt.claims', true)::jsonb ->> 'company_id')::text = "conversation_id"::text);

-- -----------------------------------------------------------------------------
-- Table: communities
-- -----------------------------------------------------------------------------
ALTER TABLE IF EXISTS "communities" ENABLE ROW LEVEL SECURITY;
ALTER TABLE IF EXISTS "communities" FORCE ROW LEVEL SECURITY;

CREATE POLICY "admin_full_access_communities" ON "communities"
    FOR ALL TO authenticated
    USING ((current_setting('request.jwt.claims', true)::jsonb ->> 'role') IN ('admin', 'super_admin'))
    WITH CHECK ((current_setting('request.jwt.claims', true)::jsonb ->> 'role') IN ('admin', 'super_admin'));

CREATE POLICY "public_read_communities" ON "communities"
    FOR SELECT TO anon, authenticated
    USING (true);

-- -----------------------------------------------------------------------------
-- Table: community_members
-- -----------------------------------------------------------------------------
ALTER TABLE IF EXISTS "community_members" ENABLE ROW LEVEL SECURITY;
ALTER TABLE IF EXISTS "community_members" FORCE ROW LEVEL SECURITY;

CREATE POLICY "admin_full_access_community_members" ON "community_members"
    FOR ALL TO authenticated
    USING ((current_setting('request.jwt.claims', true)::jsonb ->> 'role') IN ('admin', 'super_admin'))
    WITH CHECK ((current_setting('request.jwt.claims', true)::jsonb ->> 'role') IN ('admin', 'super_admin'));

CREATE POLICY "public_read_community_members" ON "community_members"
    FOR SELECT TO anon, authenticated
    USING (true);

CREATE POLICY "owner_select_community_members" ON "community_members"
    FOR SELECT TO authenticated
    USING (auth.uid()::text = "user_id"::text);

CREATE POLICY "owner_insert_community_members" ON "community_members"
    FOR INSERT TO authenticated
    WITH CHECK (auth.uid()::text = "user_id"::text);

CREATE POLICY "owner_update_community_members" ON "community_members"
    FOR UPDATE TO authenticated
    USING (auth.uid()::text = "user_id"::text)
    WITH CHECK (auth.uid()::text = "user_id"::text);

CREATE POLICY "owner_delete_community_members" ON "community_members"
    FOR DELETE TO authenticated
    USING (auth.uid()::text = "user_id"::text);

CREATE POLICY "tenant_all_community_members" ON "community_members"
    FOR ALL TO authenticated
    USING ((current_setting('request.jwt.claims', true)::jsonb ->> 'company_id')::text = "community_id"::text)
    WITH CHECK ((current_setting('request.jwt.claims', true)::jsonb ->> 'company_id')::text = "community_id"::text);

-- -----------------------------------------------------------------------------
-- Table: community_posts
-- -----------------------------------------------------------------------------
ALTER TABLE IF EXISTS "community_posts" ENABLE ROW LEVEL SECURITY;
ALTER TABLE IF EXISTS "community_posts" FORCE ROW LEVEL SECURITY;

CREATE POLICY "admin_full_access_community_posts" ON "community_posts"
    FOR ALL TO authenticated
    USING ((current_setting('request.jwt.claims', true)::jsonb ->> 'role') IN ('admin', 'super_admin'))
    WITH CHECK ((current_setting('request.jwt.claims', true)::jsonb ->> 'role') IN ('admin', 'super_admin'));

CREATE POLICY "public_read_community_posts" ON "community_posts"
    FOR SELECT TO anon, authenticated
    USING (true);

CREATE POLICY "owner_select_community_posts" ON "community_posts"
    FOR SELECT TO authenticated
    USING (auth.uid()::text = "user_id"::text);

CREATE POLICY "owner_insert_community_posts" ON "community_posts"
    FOR INSERT TO authenticated
    WITH CHECK (auth.uid()::text = "user_id"::text);

CREATE POLICY "owner_update_community_posts" ON "community_posts"
    FOR UPDATE TO authenticated
    USING (auth.uid()::text = "user_id"::text)
    WITH CHECK (auth.uid()::text = "user_id"::text);

CREATE POLICY "owner_delete_community_posts" ON "community_posts"
    FOR DELETE TO authenticated
    USING (auth.uid()::text = "user_id"::text);

CREATE POLICY "tenant_all_community_posts" ON "community_posts"
    FOR ALL TO authenticated
    USING ((current_setting('request.jwt.claims', true)::jsonb ->> 'company_id')::text = "community_id"::text)
    WITH CHECK ((current_setting('request.jwt.claims', true)::jsonb ->> 'company_id')::text = "community_id"::text);

-- -----------------------------------------------------------------------------
-- Table: community_replies
-- -----------------------------------------------------------------------------
ALTER TABLE IF EXISTS "community_replies" ENABLE ROW LEVEL SECURITY;
ALTER TABLE IF EXISTS "community_replies" FORCE ROW LEVEL SECURITY;

CREATE POLICY "admin_full_access_community_replies" ON "community_replies"
    FOR ALL TO authenticated
    USING ((current_setting('request.jwt.claims', true)::jsonb ->> 'role') IN ('admin', 'super_admin'))
    WITH CHECK ((current_setting('request.jwt.claims', true)::jsonb ->> 'role') IN ('admin', 'super_admin'));

CREATE POLICY "public_read_community_replies" ON "community_replies"
    FOR SELECT TO anon, authenticated
    USING (true);

CREATE POLICY "owner_select_community_replies" ON "community_replies"
    FOR SELECT TO authenticated
    USING (auth.uid()::text = "user_id"::text);

CREATE POLICY "owner_insert_community_replies" ON "community_replies"
    FOR INSERT TO authenticated
    WITH CHECK (auth.uid()::text = "user_id"::text);

CREATE POLICY "owner_update_community_replies" ON "community_replies"
    FOR UPDATE TO authenticated
    USING (auth.uid()::text = "user_id"::text)
    WITH CHECK (auth.uid()::text = "user_id"::text);

CREATE POLICY "owner_delete_community_replies" ON "community_replies"
    FOR DELETE TO authenticated
    USING (auth.uid()::text = "user_id"::text);

CREATE POLICY "tenant_all_community_replies" ON "community_replies"
    FOR ALL TO authenticated
    USING ((current_setting('request.jwt.claims', true)::jsonb ->> 'company_id')::text = "post_id"::text)
    WITH CHECK ((current_setting('request.jwt.claims', true)::jsonb ->> 'company_id')::text = "post_id"::text);

-- -----------------------------------------------------------------------------
-- Table: community_likes
-- -----------------------------------------------------------------------------
ALTER TABLE IF EXISTS "community_likes" ENABLE ROW LEVEL SECURITY;
ALTER TABLE IF EXISTS "community_likes" FORCE ROW LEVEL SECURITY;

CREATE POLICY "admin_full_access_community_likes" ON "community_likes"
    FOR ALL TO authenticated
    USING ((current_setting('request.jwt.claims', true)::jsonb ->> 'role') IN ('admin', 'super_admin'))
    WITH CHECK ((current_setting('request.jwt.claims', true)::jsonb ->> 'role') IN ('admin', 'super_admin'));

CREATE POLICY "public_read_community_likes" ON "community_likes"
    FOR SELECT TO anon, authenticated
    USING (true);

CREATE POLICY "owner_select_community_likes" ON "community_likes"
    FOR SELECT TO authenticated
    USING (auth.uid()::text = "user_id"::text);

CREATE POLICY "owner_insert_community_likes" ON "community_likes"
    FOR INSERT TO authenticated
    WITH CHECK (auth.uid()::text = "user_id"::text);

CREATE POLICY "owner_update_community_likes" ON "community_likes"
    FOR UPDATE TO authenticated
    USING (auth.uid()::text = "user_id"::text)
    WITH CHECK (auth.uid()::text = "user_id"::text);

CREATE POLICY "owner_delete_community_likes" ON "community_likes"
    FOR DELETE TO authenticated
    USING (auth.uid()::text = "user_id"::text);

-- -----------------------------------------------------------------------------
-- Table: subscription_plans
-- -----------------------------------------------------------------------------
ALTER TABLE IF EXISTS "subscription_plans" ENABLE ROW LEVEL SECURITY;
ALTER TABLE IF EXISTS "subscription_plans" FORCE ROW LEVEL SECURITY;

CREATE POLICY "admin_full_access_subscription_plans" ON "subscription_plans"
    FOR ALL TO authenticated
    USING ((current_setting('request.jwt.claims', true)::jsonb ->> 'role') IN ('admin', 'super_admin'))
    WITH CHECK ((current_setting('request.jwt.claims', true)::jsonb ->> 'role') IN ('admin', 'super_admin'));

CREATE POLICY "public_read_subscription_plans" ON "subscription_plans"
    FOR SELECT TO anon, authenticated
    USING (is_active = true);

-- -----------------------------------------------------------------------------
-- Table: user_subscriptions
-- -----------------------------------------------------------------------------
ALTER TABLE IF EXISTS "user_subscriptions" ENABLE ROW LEVEL SECURITY;
ALTER TABLE IF EXISTS "user_subscriptions" FORCE ROW LEVEL SECURITY;

CREATE POLICY "admin_full_access_user_subscriptions" ON "user_subscriptions"
    FOR ALL TO authenticated
    USING ((current_setting('request.jwt.claims', true)::jsonb ->> 'role') IN ('admin', 'super_admin'))
    WITH CHECK ((current_setting('request.jwt.claims', true)::jsonb ->> 'role') IN ('admin', 'super_admin'));

CREATE POLICY "owner_select_user_subscriptions" ON "user_subscriptions"
    FOR SELECT TO authenticated
    USING (auth.uid()::text = "user_id"::text);

CREATE POLICY "owner_insert_user_subscriptions" ON "user_subscriptions"
    FOR INSERT TO authenticated
    WITH CHECK (auth.uid()::text = "user_id"::text);

CREATE POLICY "owner_update_user_subscriptions" ON "user_subscriptions"
    FOR UPDATE TO authenticated
    USING (auth.uid()::text = "user_id"::text)
    WITH CHECK (auth.uid()::text = "user_id"::text);

CREATE POLICY "owner_delete_user_subscriptions" ON "user_subscriptions"
    FOR DELETE TO authenticated
    USING (auth.uid()::text = "user_id"::text);

CREATE POLICY "tenant_all_user_subscriptions" ON "user_subscriptions"
    FOR ALL TO authenticated
    USING ((current_setting('request.jwt.claims', true)::jsonb ->> 'company_id')::text = "company_id"::text)
    WITH CHECK ((current_setting('request.jwt.claims', true)::jsonb ->> 'company_id')::text = "company_id"::text);

-- -----------------------------------------------------------------------------
-- Table: payments
-- -----------------------------------------------------------------------------
ALTER TABLE IF EXISTS "payments" ENABLE ROW LEVEL SECURITY;
ALTER TABLE IF EXISTS "payments" FORCE ROW LEVEL SECURITY;

CREATE POLICY "admin_full_access_payments" ON "payments"
    FOR ALL TO authenticated
    USING ((current_setting('request.jwt.claims', true)::jsonb ->> 'role') IN ('admin', 'super_admin'))
    WITH CHECK ((current_setting('request.jwt.claims', true)::jsonb ->> 'role') IN ('admin', 'super_admin'));

CREATE POLICY "owner_select_payments" ON "payments"
    FOR SELECT TO authenticated
    USING (auth.uid()::text = "user_id"::text);

CREATE POLICY "owner_insert_payments" ON "payments"
    FOR INSERT TO authenticated
    WITH CHECK (auth.uid()::text = "user_id"::text);

CREATE POLICY "owner_update_payments" ON "payments"
    FOR UPDATE TO authenticated
    USING (auth.uid()::text = "user_id"::text)
    WITH CHECK (auth.uid()::text = "user_id"::text);

CREATE POLICY "owner_delete_payments" ON "payments"
    FOR DELETE TO authenticated
    USING (auth.uid()::text = "user_id"::text);

-- -----------------------------------------------------------------------------
-- Table: coupons
-- -----------------------------------------------------------------------------
ALTER TABLE IF EXISTS "coupons" ENABLE ROW LEVEL SECURITY;
ALTER TABLE IF EXISTS "coupons" FORCE ROW LEVEL SECURITY;

CREATE POLICY "admin_full_access_coupons" ON "coupons"
    FOR ALL TO authenticated
    USING ((current_setting('request.jwt.claims', true)::jsonb ->> 'role') IN ('admin', 'super_admin'))
    WITH CHECK ((current_setting('request.jwt.claims', true)::jsonb ->> 'role') IN ('admin', 'super_admin'));

CREATE POLICY "public_read_coupons" ON "coupons"
    FOR SELECT TO anon, authenticated
    USING (true);

-- -----------------------------------------------------------------------------
-- Table: addon_packages
-- -----------------------------------------------------------------------------
ALTER TABLE IF EXISTS "addon_packages" ENABLE ROW LEVEL SECURITY;
ALTER TABLE IF EXISTS "addon_packages" FORCE ROW LEVEL SECURITY;

CREATE POLICY "admin_full_access_addon_packages" ON "addon_packages"
    FOR ALL TO authenticated
    USING ((current_setting('request.jwt.claims', true)::jsonb ->> 'role') IN ('admin', 'super_admin'))
    WITH CHECK ((current_setting('request.jwt.claims', true)::jsonb ->> 'role') IN ('admin', 'super_admin'));

CREATE POLICY "public_read_addon_packages" ON "addon_packages"
    FOR SELECT TO anon, authenticated
    USING (true);

-- -----------------------------------------------------------------------------
-- Table: ad_packages
-- -----------------------------------------------------------------------------
ALTER TABLE IF EXISTS "ad_packages" ENABLE ROW LEVEL SECURITY;
ALTER TABLE IF EXISTS "ad_packages" FORCE ROW LEVEL SECURITY;

CREATE POLICY "admin_full_access_ad_packages" ON "ad_packages"
    FOR ALL TO authenticated
    USING ((current_setting('request.jwt.claims', true)::jsonb ->> 'role') IN ('admin', 'super_admin'))
    WITH CHECK ((current_setting('request.jwt.claims', true)::jsonb ->> 'role') IN ('admin', 'super_admin'));

CREATE POLICY "public_read_ad_packages" ON "ad_packages"
    FOR SELECT TO anon, authenticated
    USING (true);

-- -----------------------------------------------------------------------------
-- Table: ad_placements
-- -----------------------------------------------------------------------------
ALTER TABLE IF EXISTS "ad_placements" ENABLE ROW LEVEL SECURITY;
ALTER TABLE IF EXISTS "ad_placements" FORCE ROW LEVEL SECURITY;

CREATE POLICY "admin_full_access_ad_placements" ON "ad_placements"
    FOR ALL TO authenticated
    USING ((current_setting('request.jwt.claims', true)::jsonb ->> 'role') IN ('admin', 'super_admin'))
    WITH CHECK ((current_setting('request.jwt.claims', true)::jsonb ->> 'role') IN ('admin', 'super_admin'));

CREATE POLICY "public_read_ad_placements" ON "ad_placements"
    FOR SELECT TO anon, authenticated
    USING (true);

-- -----------------------------------------------------------------------------
-- Table: ad_bookings
-- -----------------------------------------------------------------------------
ALTER TABLE IF EXISTS "ad_bookings" ENABLE ROW LEVEL SECURITY;
ALTER TABLE IF EXISTS "ad_bookings" FORCE ROW LEVEL SECURITY;

CREATE POLICY "admin_full_access_ad_bookings" ON "ad_bookings"
    FOR ALL TO authenticated
    USING ((current_setting('request.jwt.claims', true)::jsonb ->> 'role') IN ('admin', 'super_admin'))
    WITH CHECK ((current_setting('request.jwt.claims', true)::jsonb ->> 'role') IN ('admin', 'super_admin'));

CREATE POLICY "owner_select_ad_bookings" ON "ad_bookings"
    FOR SELECT TO authenticated
    USING (auth.uid()::text = "user_id"::text);

CREATE POLICY "owner_insert_ad_bookings" ON "ad_bookings"
    FOR INSERT TO authenticated
    WITH CHECK (auth.uid()::text = "user_id"::text);

CREATE POLICY "owner_update_ad_bookings" ON "ad_bookings"
    FOR UPDATE TO authenticated
    USING (auth.uid()::text = "user_id"::text)
    WITH CHECK (auth.uid()::text = "user_id"::text);

CREATE POLICY "owner_delete_ad_bookings" ON "ad_bookings"
    FOR DELETE TO authenticated
    USING (auth.uid()::text = "user_id"::text);

-- -----------------------------------------------------------------------------
-- Table: ads
-- -----------------------------------------------------------------------------
ALTER TABLE IF EXISTS "ads" ENABLE ROW LEVEL SECURITY;
ALTER TABLE IF EXISTS "ads" FORCE ROW LEVEL SECURITY;

CREATE POLICY "admin_full_access_ads" ON "ads"
    FOR ALL TO authenticated
    USING ((current_setting('request.jwt.claims', true)::jsonb ->> 'role') IN ('admin', 'super_admin'))
    WITH CHECK ((current_setting('request.jwt.claims', true)::jsonb ->> 'role') IN ('admin', 'super_admin'));

CREATE POLICY "public_read_ads" ON "ads"
    FOR SELECT TO anon, authenticated
    USING (is_active = true);

CREATE POLICY "owner_select_ads" ON "ads"
    FOR SELECT TO authenticated
    USING (auth.uid()::text = "user_id"::text);

CREATE POLICY "owner_insert_ads" ON "ads"
    FOR INSERT TO authenticated
    WITH CHECK (auth.uid()::text = "user_id"::text);

CREATE POLICY "owner_update_ads" ON "ads"
    FOR UPDATE TO authenticated
    USING (auth.uid()::text = "user_id"::text)
    WITH CHECK (auth.uid()::text = "user_id"::text);

CREATE POLICY "owner_delete_ads" ON "ads"
    FOR DELETE TO authenticated
    USING (auth.uid()::text = "user_id"::text);

-- -----------------------------------------------------------------------------
-- Table: ad_analytics_daily
-- -----------------------------------------------------------------------------
ALTER TABLE IF EXISTS "ad_analytics_daily" ENABLE ROW LEVEL SECURITY;
ALTER TABLE IF EXISTS "ad_analytics_daily" FORCE ROW LEVEL SECURITY;

CREATE POLICY "admin_full_access_ad_analytics_daily" ON "ad_analytics_daily"
    FOR ALL TO authenticated
    USING ((current_setting('request.jwt.claims', true)::jsonb ->> 'role') IN ('admin', 'super_admin'))
    WITH CHECK ((current_setting('request.jwt.claims', true)::jsonb ->> 'role') IN ('admin', 'super_admin'));

CREATE POLICY "owner_select_ad_analytics_daily" ON "ad_analytics_daily"
    FOR SELECT TO authenticated
    USING (auth.uid()::text = "user_id"::text);

CREATE POLICY "owner_insert_ad_analytics_daily" ON "ad_analytics_daily"
    FOR INSERT TO authenticated
    WITH CHECK (auth.uid()::text = "user_id"::text);

CREATE POLICY "owner_update_ad_analytics_daily" ON "ad_analytics_daily"
    FOR UPDATE TO authenticated
    USING (auth.uid()::text = "user_id"::text)
    WITH CHECK (auth.uid()::text = "user_id"::text);

CREATE POLICY "owner_delete_ad_analytics_daily" ON "ad_analytics_daily"
    FOR DELETE TO authenticated
    USING (auth.uid()::text = "user_id"::text);

-- -----------------------------------------------------------------------------
-- Table: ad_blocked_dates
-- -----------------------------------------------------------------------------
ALTER TABLE IF EXISTS "ad_blocked_dates" ENABLE ROW LEVEL SECURITY;
ALTER TABLE IF EXISTS "ad_blocked_dates" FORCE ROW LEVEL SECURITY;

CREATE POLICY "admin_full_access_ad_blocked_dates" ON "ad_blocked_dates"
    FOR ALL TO authenticated
    USING ((current_setting('request.jwt.claims', true)::jsonb ->> 'role') IN ('admin', 'super_admin'))
    WITH CHECK ((current_setting('request.jwt.claims', true)::jsonb ->> 'role') IN ('admin', 'super_admin'));

CREATE POLICY "public_read_ad_blocked_dates" ON "ad_blocked_dates"
    FOR SELECT TO anon, authenticated
    USING (true);

-- -----------------------------------------------------------------------------
-- Table: ad_status_history
-- -----------------------------------------------------------------------------
ALTER TABLE IF EXISTS "ad_status_history" ENABLE ROW LEVEL SECURITY;
ALTER TABLE IF EXISTS "ad_status_history" FORCE ROW LEVEL SECURITY;

CREATE POLICY "admin_full_access_ad_status_history" ON "ad_status_history"
    FOR ALL TO authenticated
    USING ((current_setting('request.jwt.claims', true)::jsonb ->> 'role') IN ('admin', 'super_admin'))
    WITH CHECK ((current_setting('request.jwt.claims', true)::jsonb ->> 'role') IN ('admin', 'super_admin'));

CREATE POLICY "tenant_all_ad_status_history" ON "ad_status_history"
    FOR ALL TO authenticated
    USING ((current_setting('request.jwt.claims', true)::jsonb ->> 'company_id')::text = "ad_id"::text)
    WITH CHECK ((current_setting('request.jwt.claims', true)::jsonb ->> 'company_id')::text = "ad_id"::text);

-- -----------------------------------------------------------------------------
-- Table: skill_assessments
-- -----------------------------------------------------------------------------
ALTER TABLE IF EXISTS "skill_assessments" ENABLE ROW LEVEL SECURITY;
ALTER TABLE IF EXISTS "skill_assessments" FORCE ROW LEVEL SECURITY;

CREATE POLICY "admin_full_access_skill_assessments" ON "skill_assessments"
    FOR ALL TO authenticated
    USING ((current_setting('request.jwt.claims', true)::jsonb ->> 'role') IN ('admin', 'super_admin'))
    WITH CHECK ((current_setting('request.jwt.claims', true)::jsonb ->> 'role') IN ('admin', 'super_admin'));

CREATE POLICY "public_read_skill_assessments" ON "skill_assessments"
    FOR SELECT TO anon, authenticated
    USING (true);

-- -----------------------------------------------------------------------------
-- Table: assessment_questions
-- -----------------------------------------------------------------------------
ALTER TABLE IF EXISTS "assessment_questions" ENABLE ROW LEVEL SECURITY;
ALTER TABLE IF EXISTS "assessment_questions" FORCE ROW LEVEL SECURITY;

CREATE POLICY "admin_full_access_assessment_questions" ON "assessment_questions"
    FOR ALL TO authenticated
    USING ((current_setting('request.jwt.claims', true)::jsonb ->> 'role') IN ('admin', 'super_admin'))
    WITH CHECK ((current_setting('request.jwt.claims', true)::jsonb ->> 'role') IN ('admin', 'super_admin'));

-- -----------------------------------------------------------------------------
-- Table: assessment_attempts
-- -----------------------------------------------------------------------------
ALTER TABLE IF EXISTS "assessment_attempts" ENABLE ROW LEVEL SECURITY;
ALTER TABLE IF EXISTS "assessment_attempts" FORCE ROW LEVEL SECURITY;

CREATE POLICY "admin_full_access_assessment_attempts" ON "assessment_attempts"
    FOR ALL TO authenticated
    USING ((current_setting('request.jwt.claims', true)::jsonb ->> 'role') IN ('admin', 'super_admin'))
    WITH CHECK ((current_setting('request.jwt.claims', true)::jsonb ->> 'role') IN ('admin', 'super_admin'));

CREATE POLICY "owner_select_assessment_attempts" ON "assessment_attempts"
    FOR SELECT TO authenticated
    USING (auth.uid()::text = "jobseeker_id"::text);

CREATE POLICY "owner_insert_assessment_attempts" ON "assessment_attempts"
    FOR INSERT TO authenticated
    WITH CHECK (auth.uid()::text = "jobseeker_id"::text);

CREATE POLICY "owner_update_assessment_attempts" ON "assessment_attempts"
    FOR UPDATE TO authenticated
    USING (auth.uid()::text = "jobseeker_id"::text)
    WITH CHECK (auth.uid()::text = "jobseeker_id"::text);

CREATE POLICY "owner_delete_assessment_attempts" ON "assessment_attempts"
    FOR DELETE TO authenticated
    USING (auth.uid()::text = "jobseeker_id"::text);

-- -----------------------------------------------------------------------------
-- Table: notifications
-- -----------------------------------------------------------------------------
ALTER TABLE IF EXISTS "notifications" ENABLE ROW LEVEL SECURITY;
ALTER TABLE IF EXISTS "notifications" FORCE ROW LEVEL SECURITY;

CREATE POLICY "admin_full_access_notifications" ON "notifications"
    FOR ALL TO authenticated
    USING ((current_setting('request.jwt.claims', true)::jsonb ->> 'role') IN ('admin', 'super_admin'))
    WITH CHECK ((current_setting('request.jwt.claims', true)::jsonb ->> 'role') IN ('admin', 'super_admin'));

CREATE POLICY "owner_select_notifications" ON "notifications"
    FOR SELECT TO authenticated
    USING (auth.uid()::text = "user_id"::text);

CREATE POLICY "owner_insert_notifications" ON "notifications"
    FOR INSERT TO authenticated
    WITH CHECK (auth.uid()::text = "user_id"::text);

CREATE POLICY "owner_update_notifications" ON "notifications"
    FOR UPDATE TO authenticated
    USING (auth.uid()::text = "user_id"::text)
    WITH CHECK (auth.uid()::text = "user_id"::text);

CREATE POLICY "owner_delete_notifications" ON "notifications"
    FOR DELETE TO authenticated
    USING (auth.uid()::text = "user_id"::text);

-- -----------------------------------------------------------------------------
-- Table: contact_messages
-- -----------------------------------------------------------------------------
ALTER TABLE IF EXISTS "contact_messages" ENABLE ROW LEVEL SECURITY;
ALTER TABLE IF EXISTS "contact_messages" FORCE ROW LEVEL SECURITY;

CREATE POLICY "admin_full_access_contact_messages" ON "contact_messages"
    FOR ALL TO authenticated
    USING ((current_setting('request.jwt.claims', true)::jsonb ->> 'role') IN ('admin', 'super_admin'))
    WITH CHECK ((current_setting('request.jwt.claims', true)::jsonb ->> 'role') IN ('admin', 'super_admin'));

-- -----------------------------------------------------------------------------
-- Table: chatbot_feedback
-- -----------------------------------------------------------------------------
ALTER TABLE IF EXISTS "chatbot_feedback" ENABLE ROW LEVEL SECURITY;
ALTER TABLE IF EXISTS "chatbot_feedback" FORCE ROW LEVEL SECURITY;

CREATE POLICY "admin_full_access_chatbot_feedback" ON "chatbot_feedback"
    FOR ALL TO authenticated
    USING ((current_setting('request.jwt.claims', true)::jsonb ->> 'role') IN ('admin', 'super_admin'))
    WITH CHECK ((current_setting('request.jwt.claims', true)::jsonb ->> 'role') IN ('admin', 'super_admin'));

-- -----------------------------------------------------------------------------
-- Table: email_campaigns
-- -----------------------------------------------------------------------------
ALTER TABLE IF EXISTS "email_campaigns" ENABLE ROW LEVEL SECURITY;
ALTER TABLE IF EXISTS "email_campaigns" FORCE ROW LEVEL SECURITY;

CREATE POLICY "admin_full_access_email_campaigns" ON "email_campaigns"
    FOR ALL TO authenticated
    USING ((current_setting('request.jwt.claims', true)::jsonb ->> 'role') IN ('admin', 'super_admin'))
    WITH CHECK ((current_setting('request.jwt.claims', true)::jsonb ->> 'role') IN ('admin', 'super_admin'));

-- -----------------------------------------------------------------------------
-- Table: email_queue
-- -----------------------------------------------------------------------------
ALTER TABLE IF EXISTS "email_queue" ENABLE ROW LEVEL SECURITY;
ALTER TABLE IF EXISTS "email_queue" FORCE ROW LEVEL SECURITY;

CREATE POLICY "admin_full_access_email_queue" ON "email_queue"
    FOR ALL TO authenticated
    USING ((current_setting('request.jwt.claims', true)::jsonb ->> 'role') IN ('admin', 'super_admin'))
    WITH CHECK ((current_setting('request.jwt.claims', true)::jsonb ->> 'role') IN ('admin', 'super_admin'));

-- -----------------------------------------------------------------------------
-- Table: email_templates
-- -----------------------------------------------------------------------------
ALTER TABLE IF EXISTS "email_templates" ENABLE ROW LEVEL SECURITY;
ALTER TABLE IF EXISTS "email_templates" FORCE ROW LEVEL SECURITY;

CREATE POLICY "admin_full_access_email_templates" ON "email_templates"
    FOR ALL TO authenticated
    USING ((current_setting('request.jwt.claims', true)::jsonb ->> 'role') IN ('admin', 'super_admin'))
    WITH CHECK ((current_setting('request.jwt.claims', true)::jsonb ->> 'role') IN ('admin', 'super_admin'));

-- -----------------------------------------------------------------------------
-- Table: blogs
-- -----------------------------------------------------------------------------
ALTER TABLE IF EXISTS "blogs" ENABLE ROW LEVEL SECURITY;
ALTER TABLE IF EXISTS "blogs" FORCE ROW LEVEL SECURITY;

CREATE POLICY "admin_full_access_blogs" ON "blogs"
    FOR ALL TO authenticated
    USING ((current_setting('request.jwt.claims', true)::jsonb ->> 'role') IN ('admin', 'super_admin'))
    WITH CHECK ((current_setting('request.jwt.claims', true)::jsonb ->> 'role') IN ('admin', 'super_admin'));

CREATE POLICY "public_read_blogs" ON "blogs"
    FOR SELECT TO anon, authenticated
    USING (is_published = true);

CREATE POLICY "owner_select_blogs" ON "blogs"
    FOR SELECT TO authenticated
    USING (auth.uid()::text = "author_id"::text);

CREATE POLICY "owner_insert_blogs" ON "blogs"
    FOR INSERT TO authenticated
    WITH CHECK (auth.uid()::text = "author_id"::text);

CREATE POLICY "owner_update_blogs" ON "blogs"
    FOR UPDATE TO authenticated
    USING (auth.uid()::text = "author_id"::text)
    WITH CHECK (auth.uid()::text = "author_id"::text);

CREATE POLICY "owner_delete_blogs" ON "blogs"
    FOR DELETE TO authenticated
    USING (auth.uid()::text = "author_id"::text);

-- -----------------------------------------------------------------------------
-- Table: blog_categories
-- -----------------------------------------------------------------------------
ALTER TABLE IF EXISTS "blog_categories" ENABLE ROW LEVEL SECURITY;
ALTER TABLE IF EXISTS "blog_categories" FORCE ROW LEVEL SECURITY;

CREATE POLICY "admin_full_access_blog_categories" ON "blog_categories"
    FOR ALL TO authenticated
    USING ((current_setting('request.jwt.claims', true)::jsonb ->> 'role') IN ('admin', 'super_admin'))
    WITH CHECK ((current_setting('request.jwt.claims', true)::jsonb ->> 'role') IN ('admin', 'super_admin'));

CREATE POLICY "public_read_blog_categories" ON "blog_categories"
    FOR SELECT TO anon, authenticated
    USING (true);

-- -----------------------------------------------------------------------------
-- Table: blog_comments
-- -----------------------------------------------------------------------------
ALTER TABLE IF EXISTS "blog_comments" ENABLE ROW LEVEL SECURITY;
ALTER TABLE IF EXISTS "blog_comments" FORCE ROW LEVEL SECURITY;

CREATE POLICY "admin_full_access_blog_comments" ON "blog_comments"
    FOR ALL TO authenticated
    USING ((current_setting('request.jwt.claims', true)::jsonb ->> 'role') IN ('admin', 'super_admin'))
    WITH CHECK ((current_setting('request.jwt.claims', true)::jsonb ->> 'role') IN ('admin', 'super_admin'));

CREATE POLICY "public_read_blog_comments" ON "blog_comments"
    FOR SELECT TO anon, authenticated
    USING (true);

CREATE POLICY "owner_select_blog_comments" ON "blog_comments"
    FOR SELECT TO authenticated
    USING (auth.uid()::text = "user_id"::text);

CREATE POLICY "owner_insert_blog_comments" ON "blog_comments"
    FOR INSERT TO authenticated
    WITH CHECK (auth.uid()::text = "user_id"::text);

CREATE POLICY "owner_update_blog_comments" ON "blog_comments"
    FOR UPDATE TO authenticated
    USING (auth.uid()::text = "user_id"::text)
    WITH CHECK (auth.uid()::text = "user_id"::text);

CREATE POLICY "owner_delete_blog_comments" ON "blog_comments"
    FOR DELETE TO authenticated
    USING (auth.uid()::text = "user_id"::text);

-- -----------------------------------------------------------------------------
-- Table: faqs
-- -----------------------------------------------------------------------------
ALTER TABLE IF EXISTS "faqs" ENABLE ROW LEVEL SECURITY;
ALTER TABLE IF EXISTS "faqs" FORCE ROW LEVEL SECURITY;

CREATE POLICY "admin_full_access_faqs" ON "faqs"
    FOR ALL TO authenticated
    USING ((current_setting('request.jwt.claims', true)::jsonb ->> 'role') IN ('admin', 'super_admin'))
    WITH CHECK ((current_setting('request.jwt.claims', true)::jsonb ->> 'role') IN ('admin', 'super_admin'));

CREATE POLICY "public_read_faqs" ON "faqs"
    FOR SELECT TO anon, authenticated
    USING (is_active = true);

-- -----------------------------------------------------------------------------
-- Table: faq_categories
-- -----------------------------------------------------------------------------
ALTER TABLE IF EXISTS "faq_categories" ENABLE ROW LEVEL SECURITY;
ALTER TABLE IF EXISTS "faq_categories" FORCE ROW LEVEL SECURITY;

CREATE POLICY "admin_full_access_faq_categories" ON "faq_categories"
    FOR ALL TO authenticated
    USING ((current_setting('request.jwt.claims', true)::jsonb ->> 'role') IN ('admin', 'super_admin'))
    WITH CHECK ((current_setting('request.jwt.claims', true)::jsonb ->> 'role') IN ('admin', 'super_admin'));

CREATE POLICY "public_read_faq_categories" ON "faq_categories"
    FOR SELECT TO anon, authenticated
    USING (true);

-- -----------------------------------------------------------------------------
-- Table: pages
-- -----------------------------------------------------------------------------
ALTER TABLE IF EXISTS "pages" ENABLE ROW LEVEL SECURITY;
ALTER TABLE IF EXISTS "pages" FORCE ROW LEVEL SECURITY;

CREATE POLICY "admin_full_access_pages" ON "pages"
    FOR ALL TO authenticated
    USING ((current_setting('request.jwt.claims', true)::jsonb ->> 'role') IN ('admin', 'super_admin'))
    WITH CHECK ((current_setting('request.jwt.claims', true)::jsonb ->> 'role') IN ('admin', 'super_admin'));

CREATE POLICY "public_read_pages" ON "pages"
    FOR SELECT TO anon, authenticated
    USING (is_active = true);

-- -----------------------------------------------------------------------------
-- Table: menus
-- -----------------------------------------------------------------------------
ALTER TABLE IF EXISTS "menus" ENABLE ROW LEVEL SECURITY;
ALTER TABLE IF EXISTS "menus" FORCE ROW LEVEL SECURITY;

CREATE POLICY "admin_full_access_menus" ON "menus"
    FOR ALL TO authenticated
    USING ((current_setting('request.jwt.claims', true)::jsonb ->> 'role') IN ('admin', 'super_admin'))
    WITH CHECK ((current_setting('request.jwt.claims', true)::jsonb ->> 'role') IN ('admin', 'super_admin'));

CREATE POLICY "public_read_menus" ON "menus"
    FOR SELECT TO anon, authenticated
    USING (true);

-- -----------------------------------------------------------------------------
-- Table: job_categories
-- -----------------------------------------------------------------------------
ALTER TABLE IF EXISTS "job_categories" ENABLE ROW LEVEL SECURITY;
ALTER TABLE IF EXISTS "job_categories" FORCE ROW LEVEL SECURITY;

CREATE POLICY "admin_full_access_job_categories" ON "job_categories"
    FOR ALL TO authenticated
    USING ((current_setting('request.jwt.claims', true)::jsonb ->> 'role') IN ('admin', 'super_admin'))
    WITH CHECK ((current_setting('request.jwt.claims', true)::jsonb ->> 'role') IN ('admin', 'super_admin'));

CREATE POLICY "public_read_job_categories" ON "job_categories"
    FOR SELECT TO anon, authenticated
    USING (true);

-- -----------------------------------------------------------------------------
-- Table: countries
-- -----------------------------------------------------------------------------
ALTER TABLE IF EXISTS "countries" ENABLE ROW LEVEL SECURITY;
ALTER TABLE IF EXISTS "countries" FORCE ROW LEVEL SECURITY;

CREATE POLICY "admin_full_access_countries" ON "countries"
    FOR ALL TO authenticated
    USING ((current_setting('request.jwt.claims', true)::jsonb ->> 'role') IN ('admin', 'super_admin'))
    WITH CHECK ((current_setting('request.jwt.claims', true)::jsonb ->> 'role') IN ('admin', 'super_admin'));

CREATE POLICY "public_read_countries" ON "countries"
    FOR SELECT TO anon, authenticated
    USING (true);

-- -----------------------------------------------------------------------------
-- Table: states
-- -----------------------------------------------------------------------------
ALTER TABLE IF EXISTS "states" ENABLE ROW LEVEL SECURITY;
ALTER TABLE IF EXISTS "states" FORCE ROW LEVEL SECURITY;

CREATE POLICY "admin_full_access_states" ON "states"
    FOR ALL TO authenticated
    USING ((current_setting('request.jwt.claims', true)::jsonb ->> 'role') IN ('admin', 'super_admin'))
    WITH CHECK ((current_setting('request.jwt.claims', true)::jsonb ->> 'role') IN ('admin', 'super_admin'));

CREATE POLICY "public_read_states" ON "states"
    FOR SELECT TO anon, authenticated
    USING (true);

-- -----------------------------------------------------------------------------
-- Table: districts
-- -----------------------------------------------------------------------------
ALTER TABLE IF EXISTS "districts" ENABLE ROW LEVEL SECURITY;
ALTER TABLE IF EXISTS "districts" FORCE ROW LEVEL SECURITY;

CREATE POLICY "admin_full_access_districts" ON "districts"
    FOR ALL TO authenticated
    USING ((current_setting('request.jwt.claims', true)::jsonb ->> 'role') IN ('admin', 'super_admin'))
    WITH CHECK ((current_setting('request.jwt.claims', true)::jsonb ->> 'role') IN ('admin', 'super_admin'));

CREATE POLICY "public_read_districts" ON "districts"
    FOR SELECT TO anon, authenticated
    USING (true);

-- -----------------------------------------------------------------------------
-- Table: talukas
-- -----------------------------------------------------------------------------
ALTER TABLE IF EXISTS "talukas" ENABLE ROW LEVEL SECURITY;
ALTER TABLE IF EXISTS "talukas" FORCE ROW LEVEL SECURITY;

CREATE POLICY "admin_full_access_talukas" ON "talukas"
    FOR ALL TO authenticated
    USING ((current_setting('request.jwt.claims', true)::jsonb ->> 'role') IN ('admin', 'super_admin'))
    WITH CHECK ((current_setting('request.jwt.claims', true)::jsonb ->> 'role') IN ('admin', 'super_admin'));

CREATE POLICY "public_read_talukas" ON "talukas"
    FOR SELECT TO anon, authenticated
    USING (true);

-- -----------------------------------------------------------------------------
-- Table: villages
-- -----------------------------------------------------------------------------
ALTER TABLE IF EXISTS "villages" ENABLE ROW LEVEL SECURITY;
ALTER TABLE IF EXISTS "villages" FORCE ROW LEVEL SECURITY;

CREATE POLICY "admin_full_access_villages" ON "villages"
    FOR ALL TO authenticated
    USING ((current_setting('request.jwt.claims', true)::jsonb ->> 'role') IN ('admin', 'super_admin'))
    WITH CHECK ((current_setting('request.jwt.claims', true)::jsonb ->> 'role') IN ('admin', 'super_admin'));

CREATE POLICY "public_read_villages" ON "villages"
    FOR SELECT TO anon, authenticated
    USING (true);

-- -----------------------------------------------------------------------------
-- Table: translations
-- -----------------------------------------------------------------------------
ALTER TABLE IF EXISTS "translations" ENABLE ROW LEVEL SECURITY;
ALTER TABLE IF EXISTS "translations" FORCE ROW LEVEL SECURITY;

CREATE POLICY "admin_full_access_translations" ON "translations"
    FOR ALL TO authenticated
    USING ((current_setting('request.jwt.claims', true)::jsonb ->> 'role') IN ('admin', 'super_admin'))
    WITH CHECK ((current_setting('request.jwt.claims', true)::jsonb ->> 'role') IN ('admin', 'super_admin'));

CREATE POLICY "public_read_translations" ON "translations"
    FOR SELECT TO anon, authenticated
    USING (true);

-- -----------------------------------------------------------------------------
-- Table: seo_404_logs
-- -----------------------------------------------------------------------------
ALTER TABLE IF EXISTS "seo_404_logs" ENABLE ROW LEVEL SECURITY;
ALTER TABLE IF EXISTS "seo_404_logs" FORCE ROW LEVEL SECURITY;

CREATE POLICY "admin_full_access_seo_404_logs" ON "seo_404_logs"
    FOR ALL TO authenticated
    USING ((current_setting('request.jwt.claims', true)::jsonb ->> 'role') IN ('admin', 'super_admin'))
    WITH CHECK ((current_setting('request.jwt.claims', true)::jsonb ->> 'role') IN ('admin', 'super_admin'));

-- -----------------------------------------------------------------------------
-- Table: seo_audit_issues
-- -----------------------------------------------------------------------------
ALTER TABLE IF EXISTS "seo_audit_issues" ENABLE ROW LEVEL SECURITY;
ALTER TABLE IF EXISTS "seo_audit_issues" FORCE ROW LEVEL SECURITY;

CREATE POLICY "admin_full_access_seo_audit_issues" ON "seo_audit_issues"
    FOR ALL TO authenticated
    USING ((current_setting('request.jwt.claims', true)::jsonb ->> 'role') IN ('admin', 'super_admin'))
    WITH CHECK ((current_setting('request.jwt.claims', true)::jsonb ->> 'role') IN ('admin', 'super_admin'));

-- -----------------------------------------------------------------------------
-- Table: seo_audit_runs
-- -----------------------------------------------------------------------------
ALTER TABLE IF EXISTS "seo_audit_runs" ENABLE ROW LEVEL SECURITY;
ALTER TABLE IF EXISTS "seo_audit_runs" FORCE ROW LEVEL SECURITY;

CREATE POLICY "admin_full_access_seo_audit_runs" ON "seo_audit_runs"
    FOR ALL TO authenticated
    USING ((current_setting('request.jwt.claims', true)::jsonb ->> 'role') IN ('admin', 'super_admin'))
    WITH CHECK ((current_setting('request.jwt.claims', true)::jsonb ->> 'role') IN ('admin', 'super_admin'));

-- -----------------------------------------------------------------------------
-- Table: seo_automation_jobs
-- -----------------------------------------------------------------------------
ALTER TABLE IF EXISTS "seo_automation_jobs" ENABLE ROW LEVEL SECURITY;
ALTER TABLE IF EXISTS "seo_automation_jobs" FORCE ROW LEVEL SECURITY;

CREATE POLICY "admin_full_access_seo_automation_jobs" ON "seo_automation_jobs"
    FOR ALL TO authenticated
    USING ((current_setting('request.jwt.claims', true)::jsonb ->> 'role') IN ('admin', 'super_admin'))
    WITH CHECK ((current_setting('request.jwt.claims', true)::jsonb ->> 'role') IN ('admin', 'super_admin'));

-- -----------------------------------------------------------------------------
-- Table: seo_competitors
-- -----------------------------------------------------------------------------
ALTER TABLE IF EXISTS "seo_competitors" ENABLE ROW LEVEL SECURITY;
ALTER TABLE IF EXISTS "seo_competitors" FORCE ROW LEVEL SECURITY;

CREATE POLICY "admin_full_access_seo_competitors" ON "seo_competitors"
    FOR ALL TO authenticated
    USING ((current_setting('request.jwt.claims', true)::jsonb ->> 'role') IN ('admin', 'super_admin'))
    WITH CHECK ((current_setting('request.jwt.claims', true)::jsonb ->> 'role') IN ('admin', 'super_admin'));

-- -----------------------------------------------------------------------------
-- Table: seo_indexing_logs
-- -----------------------------------------------------------------------------
ALTER TABLE IF EXISTS "seo_indexing_logs" ENABLE ROW LEVEL SECURITY;
ALTER TABLE IF EXISTS "seo_indexing_logs" FORCE ROW LEVEL SECURITY;

CREATE POLICY "admin_full_access_seo_indexing_logs" ON "seo_indexing_logs"
    FOR ALL TO authenticated
    USING ((current_setting('request.jwt.claims', true)::jsonb ->> 'role') IN ('admin', 'super_admin'))
    WITH CHECK ((current_setting('request.jwt.claims', true)::jsonb ->> 'role') IN ('admin', 'super_admin'));

-- -----------------------------------------------------------------------------
-- Table: seo_indexing_queue
-- -----------------------------------------------------------------------------
ALTER TABLE IF EXISTS "seo_indexing_queue" ENABLE ROW LEVEL SECURITY;
ALTER TABLE IF EXISTS "seo_indexing_queue" FORCE ROW LEVEL SECURITY;

CREATE POLICY "admin_full_access_seo_indexing_queue" ON "seo_indexing_queue"
    FOR ALL TO authenticated
    USING ((current_setting('request.jwt.claims', true)::jsonb ->> 'role') IN ('admin', 'super_admin'))
    WITH CHECK ((current_setting('request.jwt.claims', true)::jsonb ->> 'role') IN ('admin', 'super_admin'));

-- -----------------------------------------------------------------------------
-- Table: seo_integrations
-- -----------------------------------------------------------------------------
ALTER TABLE IF EXISTS "seo_integrations" ENABLE ROW LEVEL SECURITY;
ALTER TABLE IF EXISTS "seo_integrations" FORCE ROW LEVEL SECURITY;

CREATE POLICY "admin_full_access_seo_integrations" ON "seo_integrations"
    FOR ALL TO authenticated
    USING ((current_setting('request.jwt.claims', true)::jsonb ->> 'role') IN ('admin', 'super_admin'))
    WITH CHECK ((current_setting('request.jwt.claims', true)::jsonb ->> 'role') IN ('admin', 'super_admin'));

-- -----------------------------------------------------------------------------
-- Table: seo_keywords
-- -----------------------------------------------------------------------------
ALTER TABLE IF EXISTS "seo_keywords" ENABLE ROW LEVEL SECURITY;
ALTER TABLE IF EXISTS "seo_keywords" FORCE ROW LEVEL SECURITY;

CREATE POLICY "admin_full_access_seo_keywords" ON "seo_keywords"
    FOR ALL TO authenticated
    USING ((current_setting('request.jwt.claims', true)::jsonb ->> 'role') IN ('admin', 'super_admin'))
    WITH CHECK ((current_setting('request.jwt.claims', true)::jsonb ->> 'role') IN ('admin', 'super_admin'));

-- -----------------------------------------------------------------------------
-- Table: seo_local_business
-- -----------------------------------------------------------------------------
ALTER TABLE IF EXISTS "seo_local_business" ENABLE ROW LEVEL SECURITY;
ALTER TABLE IF EXISTS "seo_local_business" FORCE ROW LEVEL SECURITY;

CREATE POLICY "admin_full_access_seo_local_business" ON "seo_local_business"
    FOR ALL TO authenticated
    USING ((current_setting('request.jwt.claims', true)::jsonb ->> 'role') IN ('admin', 'super_admin'))
    WITH CHECK ((current_setting('request.jwt.claims', true)::jsonb ->> 'role') IN ('admin', 'super_admin'));

CREATE POLICY "public_read_seo_local_business" ON "seo_local_business"
    FOR SELECT TO anon, authenticated
    USING (true);

-- -----------------------------------------------------------------------------
-- Table: seo_notifications
-- -----------------------------------------------------------------------------
ALTER TABLE IF EXISTS "seo_notifications" ENABLE ROW LEVEL SECURITY;
ALTER TABLE IF EXISTS "seo_notifications" FORCE ROW LEVEL SECURITY;

CREATE POLICY "admin_full_access_seo_notifications" ON "seo_notifications"
    FOR ALL TO authenticated
    USING ((current_setting('request.jwt.claims', true)::jsonb ->> 'role') IN ('admin', 'super_admin'))
    WITH CHECK ((current_setting('request.jwt.claims', true)::jsonb ->> 'role') IN ('admin', 'super_admin'));

-- -----------------------------------------------------------------------------
-- Table: seo_page_metadata
-- -----------------------------------------------------------------------------
ALTER TABLE IF EXISTS "seo_page_metadata" ENABLE ROW LEVEL SECURITY;
ALTER TABLE IF EXISTS "seo_page_metadata" FORCE ROW LEVEL SECURITY;

CREATE POLICY "admin_full_access_seo_page_metadata" ON "seo_page_metadata"
    FOR ALL TO authenticated
    USING ((current_setting('request.jwt.claims', true)::jsonb ->> 'role') IN ('admin', 'super_admin'))
    WITH CHECK ((current_setting('request.jwt.claims', true)::jsonb ->> 'role') IN ('admin', 'super_admin'));

CREATE POLICY "public_read_seo_page_metadata" ON "seo_page_metadata"
    FOR SELECT TO anon, authenticated
    USING (true);

-- -----------------------------------------------------------------------------
-- Table: seo_performance_reports
-- -----------------------------------------------------------------------------
ALTER TABLE IF EXISTS "seo_performance_reports" ENABLE ROW LEVEL SECURITY;
ALTER TABLE IF EXISTS "seo_performance_reports" FORCE ROW LEVEL SECURITY;

CREATE POLICY "admin_full_access_seo_performance_reports" ON "seo_performance_reports"
    FOR ALL TO authenticated
    USING ((current_setting('request.jwt.claims', true)::jsonb ->> 'role') IN ('admin', 'super_admin'))
    WITH CHECK ((current_setting('request.jwt.claims', true)::jsonb ->> 'role') IN ('admin', 'super_admin'));

-- -----------------------------------------------------------------------------
-- Table: seo_schema_settings
-- -----------------------------------------------------------------------------
ALTER TABLE IF EXISTS "seo_schema_settings" ENABLE ROW LEVEL SECURITY;
ALTER TABLE IF EXISTS "seo_schema_settings" FORCE ROW LEVEL SECURITY;

CREATE POLICY "admin_full_access_seo_schema_settings" ON "seo_schema_settings"
    FOR ALL TO authenticated
    USING ((current_setting('request.jwt.claims', true)::jsonb ->> 'role') IN ('admin', 'super_admin'))
    WITH CHECK ((current_setting('request.jwt.claims', true)::jsonb ->> 'role') IN ('admin', 'super_admin'));

CREATE POLICY "public_read_seo_schema_settings" ON "seo_schema_settings"
    FOR SELECT TO anon, authenticated
    USING (true);

-- -----------------------------------------------------------------------------
-- Table: activity_log
-- -----------------------------------------------------------------------------
ALTER TABLE IF EXISTS "activity_log" ENABLE ROW LEVEL SECURITY;
ALTER TABLE IF EXISTS "activity_log" FORCE ROW LEVEL SECURITY;

CREATE POLICY "admin_full_access_activity_log" ON "activity_log"
    FOR ALL TO authenticated
    USING ((current_setting('request.jwt.claims', true)::jsonb ->> 'role') IN ('admin', 'super_admin'))
    WITH CHECK ((current_setting('request.jwt.claims', true)::jsonb ->> 'role') IN ('admin', 'super_admin'));

-- -----------------------------------------------------------------------------
-- Table: automation_funnels
-- -----------------------------------------------------------------------------
ALTER TABLE IF EXISTS "automation_funnels" ENABLE ROW LEVEL SECURITY;
ALTER TABLE IF EXISTS "automation_funnels" FORCE ROW LEVEL SECURITY;

CREATE POLICY "admin_full_access_automation_funnels" ON "automation_funnels"
    FOR ALL TO authenticated
    USING ((current_setting('request.jwt.claims', true)::jsonb ->> 'role') IN ('admin', 'super_admin'))
    WITH CHECK ((current_setting('request.jwt.claims', true)::jsonb ->> 'role') IN ('admin', 'super_admin'));

-- -----------------------------------------------------------------------------
-- Table: bulk_import_batches
-- -----------------------------------------------------------------------------
ALTER TABLE IF EXISTS "bulk_import_batches" ENABLE ROW LEVEL SECURITY;
ALTER TABLE IF EXISTS "bulk_import_batches" FORCE ROW LEVEL SECURITY;

CREATE POLICY "admin_full_access_bulk_import_batches" ON "bulk_import_batches"
    FOR ALL TO authenticated
    USING ((current_setting('request.jwt.claims', true)::jsonb ->> 'role') IN ('admin', 'super_admin'))
    WITH CHECK ((current_setting('request.jwt.claims', true)::jsonb ->> 'role') IN ('admin', 'super_admin'));

-- -----------------------------------------------------------------------------
-- Table: bulk_import_urls
-- -----------------------------------------------------------------------------
ALTER TABLE IF EXISTS "bulk_import_urls" ENABLE ROW LEVEL SECURITY;
ALTER TABLE IF EXISTS "bulk_import_urls" FORCE ROW LEVEL SECURITY;

CREATE POLICY "admin_full_access_bulk_import_urls" ON "bulk_import_urls"
    FOR ALL TO authenticated
    USING ((current_setting('request.jwt.claims', true)::jsonb ->> 'role') IN ('admin', 'super_admin'))
    WITH CHECK ((current_setting('request.jwt.claims', true)::jsonb ->> 'role') IN ('admin', 'super_admin'));

-- -----------------------------------------------------------------------------
-- Table: fraud_reports
-- -----------------------------------------------------------------------------
ALTER TABLE IF EXISTS "fraud_reports" ENABLE ROW LEVEL SECURITY;
ALTER TABLE IF EXISTS "fraud_reports" FORCE ROW LEVEL SECURITY;

CREATE POLICY "admin_full_access_fraud_reports" ON "fraud_reports"
    FOR ALL TO authenticated
    USING ((current_setting('request.jwt.claims', true)::jsonb ->> 'role') IN ('admin', 'super_admin'))
    WITH CHECK ((current_setting('request.jwt.claims', true)::jsonb ->> 'role') IN ('admin', 'super_admin'));

CREATE POLICY "owner_select_fraud_reports" ON "fraud_reports"
    FOR SELECT TO authenticated
    USING (auth.uid()::text = "reporter_user_id"::text);

CREATE POLICY "owner_insert_fraud_reports" ON "fraud_reports"
    FOR INSERT TO authenticated
    WITH CHECK (auth.uid()::text = "reporter_user_id"::text);

CREATE POLICY "owner_update_fraud_reports" ON "fraud_reports"
    FOR UPDATE TO authenticated
    USING (auth.uid()::text = "reporter_user_id"::text)
    WITH CHECK (auth.uid()::text = "reporter_user_id"::text);

CREATE POLICY "owner_delete_fraud_reports" ON "fraud_reports"
    FOR DELETE TO authenticated
    USING (auth.uid()::text = "reporter_user_id"::text);

CREATE POLICY "tenant_all_fraud_reports" ON "fraud_reports"
    FOR ALL TO authenticated
    USING ((current_setting('request.jwt.claims', true)::jsonb ->> 'company_id')::text = "reported_company_id"::text)
    WITH CHECK ((current_setting('request.jwt.claims', true)::jsonb ->> 'company_id')::text = "reported_company_id"::text);

-- -----------------------------------------------------------------------------
-- Table: idempotency_keys
-- -----------------------------------------------------------------------------
ALTER TABLE IF EXISTS "idempotency_keys" ENABLE ROW LEVEL SECURITY;
ALTER TABLE IF EXISTS "idempotency_keys" FORCE ROW LEVEL SECURITY;

CREATE POLICY "admin_full_access_idempotency_keys" ON "idempotency_keys"
    FOR ALL TO authenticated
    USING ((current_setting('request.jwt.claims', true)::jsonb ->> 'role') IN ('admin', 'super_admin'))
    WITH CHECK ((current_setting('request.jwt.claims', true)::jsonb ->> 'role') IN ('admin', 'super_admin'));

-- -----------------------------------------------------------------------------
-- Table: migration_history
-- -----------------------------------------------------------------------------
ALTER TABLE IF EXISTS "migration_history" ENABLE ROW LEVEL SECURITY;
ALTER TABLE IF EXISTS "migration_history" FORCE ROW LEVEL SECURITY;

CREATE POLICY "admin_full_access_migration_history" ON "migration_history"
    FOR ALL TO authenticated
    USING ((current_setting('request.jwt.claims', true)::jsonb ->> 'role') IN ('admin', 'super_admin'))
    WITH CHECK ((current_setting('request.jwt.claims', true)::jsonb ->> 'role') IN ('admin', 'super_admin'));

-- -----------------------------------------------------------------------------
-- Table: migrations
-- -----------------------------------------------------------------------------
ALTER TABLE IF EXISTS "migrations" ENABLE ROW LEVEL SECURITY;
ALTER TABLE IF EXISTS "migrations" FORCE ROW LEVEL SECURITY;

CREATE POLICY "admin_full_access_migrations" ON "migrations"
    FOR ALL TO authenticated
    USING ((current_setting('request.jwt.claims', true)::jsonb ->> 'role') IN ('admin', 'super_admin'))
    WITH CHECK ((current_setting('request.jwt.claims', true)::jsonb ->> 'role') IN ('admin', 'super_admin'));

-- -----------------------------------------------------------------------------
-- Table: moderation_logs
-- -----------------------------------------------------------------------------
ALTER TABLE IF EXISTS "moderation_logs" ENABLE ROW LEVEL SECURITY;
ALTER TABLE IF EXISTS "moderation_logs" FORCE ROW LEVEL SECURITY;

CREATE POLICY "admin_full_access_moderation_logs" ON "moderation_logs"
    FOR ALL TO authenticated
    USING ((current_setting('request.jwt.claims', true)::jsonb ->> 'role') IN ('admin', 'super_admin'))
    WITH CHECK ((current_setting('request.jwt.claims', true)::jsonb ->> 'role') IN ('admin', 'super_admin'));

CREATE POLICY "owner_select_moderation_logs" ON "moderation_logs"
    FOR SELECT TO authenticated
    USING (auth.uid()::text = "uploader_user_id"::text);

CREATE POLICY "owner_insert_moderation_logs" ON "moderation_logs"
    FOR INSERT TO authenticated
    WITH CHECK (auth.uid()::text = "uploader_user_id"::text);

CREATE POLICY "owner_update_moderation_logs" ON "moderation_logs"
    FOR UPDATE TO authenticated
    USING (auth.uid()::text = "uploader_user_id"::text)
    WITH CHECK (auth.uid()::text = "uploader_user_id"::text);

CREATE POLICY "owner_delete_moderation_logs" ON "moderation_logs"
    FOR DELETE TO authenticated
    USING (auth.uid()::text = "uploader_user_id"::text);

-- -----------------------------------------------------------------------------
-- Table: optimized_images
-- -----------------------------------------------------------------------------
ALTER TABLE IF EXISTS "optimized_images" ENABLE ROW LEVEL SECURITY;
ALTER TABLE IF EXISTS "optimized_images" FORCE ROW LEVEL SECURITY;

CREATE POLICY "admin_full_access_optimized_images" ON "optimized_images"
    FOR ALL TO authenticated
    USING ((current_setting('request.jwt.claims', true)::jsonb ->> 'role') IN ('admin', 'super_admin'))
    WITH CHECK ((current_setting('request.jwt.claims', true)::jsonb ->> 'role') IN ('admin', 'super_admin'));

-- -----------------------------------------------------------------------------
-- Table: site_settings
-- -----------------------------------------------------------------------------
ALTER TABLE IF EXISTS "site_settings" ENABLE ROW LEVEL SECURITY;
ALTER TABLE IF EXISTS "site_settings" FORCE ROW LEVEL SECURITY;

CREATE POLICY "admin_full_access_site_settings" ON "site_settings"
    FOR ALL TO authenticated
    USING ((current_setting('request.jwt.claims', true)::jsonb ->> 'role') IN ('admin', 'super_admin'))
    WITH CHECK ((current_setting('request.jwt.claims', true)::jsonb ->> 'role') IN ('admin', 'super_admin'));

CREATE POLICY "public_read_site_settings" ON "site_settings"
    FOR SELECT TO anon, authenticated
    USING (true);

-- -----------------------------------------------------------------------------
-- Table: system_updates
-- -----------------------------------------------------------------------------
ALTER TABLE IF EXISTS "system_updates" ENABLE ROW LEVEL SECURITY;
ALTER TABLE IF EXISTS "system_updates" FORCE ROW LEVEL SECURITY;

CREATE POLICY "admin_full_access_system_updates" ON "system_updates"
    FOR ALL TO authenticated
    USING ((current_setting('request.jwt.claims', true)::jsonb ->> 'role') IN ('admin', 'super_admin'))
    WITH CHECK ((current_setting('request.jwt.claims', true)::jsonb ->> 'role') IN ('admin', 'super_admin'));

-- -----------------------------------------------------------------------------
-- Table: utm_conversions
-- -----------------------------------------------------------------------------
ALTER TABLE IF EXISTS "utm_conversions" ENABLE ROW LEVEL SECURITY;
ALTER TABLE IF EXISTS "utm_conversions" FORCE ROW LEVEL SECURITY;

CREATE POLICY "admin_full_access_utm_conversions" ON "utm_conversions"
    FOR ALL TO authenticated
    USING ((current_setting('request.jwt.claims', true)::jsonb ->> 'role') IN ('admin', 'super_admin'))
    WITH CHECK ((current_setting('request.jwt.claims', true)::jsonb ->> 'role') IN ('admin', 'super_admin'));

-- -----------------------------------------------------------------------------
-- Table: webhook_events
-- -----------------------------------------------------------------------------
ALTER TABLE IF EXISTS "webhook_events" ENABLE ROW LEVEL SECURITY;
ALTER TABLE IF EXISTS "webhook_events" FORCE ROW LEVEL SECURITY;

CREATE POLICY "admin_full_access_webhook_events" ON "webhook_events"
    FOR ALL TO authenticated
    USING ((current_setting('request.jwt.claims', true)::jsonb ->> 'role') IN ('admin', 'super_admin'))
    WITH CHECK ((current_setting('request.jwt.claims', true)::jsonb ->> 'role') IN ('admin', 'super_admin'));

-- -----------------------------------------------------------------------------
-- Table: rls_policies
-- -----------------------------------------------------------------------------
ALTER TABLE IF EXISTS "rls_policies" ENABLE ROW LEVEL SECURITY;
ALTER TABLE IF EXISTS "rls_policies" FORCE ROW LEVEL SECURITY;

CREATE POLICY "admin_full_access_rls_policies" ON "rls_policies"
    FOR ALL TO authenticated
    USING ((current_setting('request.jwt.claims', true)::jsonb ->> 'role') IN ('admin', 'super_admin'))
    WITH CHECK ((current_setting('request.jwt.claims', true)::jsonb ->> 'role') IN ('admin', 'super_admin'));
