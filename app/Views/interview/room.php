<?php
/**
 * NexHire — Google Meet-Style In-App Video Conference Room
 * Multi-party meetings (Candidate, Recruiter, HR, Technical Leads, up to 10 attendees)
 * Features:
 *   - Edge-to-edge full screen (suppresses dashboard navbar and sidebar)
 *   - Dynamic auto-fitting grid & spotlight presentation stage
 *   - Real WebRTC audio/video + screen sharing
 *   - Real-time unread message counter badge on chat dock button
 *   - Host controls: Mute participant and Remove/Kick participant
 *   - Google Meet "Leave" (re-joinable) vs "End Meeting for Everyone" workflows
 *   - Recruiter Candidate Profile drawer (Phone, Email, Experience, Education, Skills tags, Resume CV)
 *   - Real-time auto-saving evaluation notes scratchpad
 */
?>
<link rel="stylesheet" href="<?= asset('css/interview-room.css') ?>">

<!-- Top Toast Alert -->
<div id="roomToast" class="room-toast">
    <i class="fas fa-check-circle" style="color:#00d9a5;"></i>
    <span id="roomToastText">Notification</span>
</div>

<!-- Main Conference App -->
<div id="conferenceApp" inert aria-hidden="true">
    
    <!-- Stage Area: Video Grid & Presentation Stage -->
    <div id="stageArea">
        
        <!-- Top Bar -->
        <div class="meeting-top-bar">
            <div class="meeting-title-box">
                <h1><?= e($interview['job_title']) ?> &bull; <?= e($interview['company_name'] ?? 'Interview') ?></h1>
                <span class="meeting-badge">
                    <i class="fas fa-users"></i> <span id="participantCountText">1 in meeting</span>
                </span>
            </div>
            
            <div class="nh-d-flex nh-ai-center nh-gap-10">
                <?php if ($isRecruiter): ?>
                <button type="button" class="btn-invite-panelist" data-csp-click="openInviteModal" title="Invite HR / Technical Panelists">
                    <i class="fas fa-user-plus"></i> <span class="btn-invite-text">Invite Panelist</span>
                </button>
                <?php endif; ?>
                <div class="meeting-timer" id="callTimer">00:00</div>
            </div>
        </div>

        <!-- Candidate Spotlight Quick Bar for Recruiters -->
        <?php if ($isRecruiter): ?>
            <?php 
            $resumeFile = $interview['resume_path'] ?? ($profile['resume_path'] ?? null); 
            $candName = $candidateUser['full_name'] ?? $interview['seeker_name'];
            $candRole = $profile['profile_headline'] ?? 'Candidate / Jobseeker';
            $candExp = !empty($profile['total_experience_years']) ? $profile['total_experience_years'] . ' Yrs Exp' : 'Fresher';
            $candMobile = $candidateUser['mobile'] ?? 'N/A';
            $candEmail = $candidateUser['email'] ?? ($interview['seeker_email'] ?? 'N/A');
            ?>
            <div class="candidate-spotlight-bar">
                <div class="spotlight-left" data-csp-click="toggleSidebarTab" data-csp-arg0="profile" title="Click to view full candidate profile & evaluation notes">
                    <div class="spotlight-avatar">
                        <?php if (!empty($candidateUser['profile_photo'])): ?>
                            <img loading="lazy" decoding="async" src="<?= e(asset('uploads/' . $candidateUser['profile_photo'])) ?>" alt="<?= e($candName) ?>" width="42" height="42">
                        <?php else: ?>
                            <?= e(getInitials($candName)) ?>
                        <?php endif; ?>
                    </div>
                    <div class="spotlight-info">
                        <div class="spotlight-name">
                            <span>Candidate:</span> <strong><?= e($candName) ?></strong>
                            <span class="spotlight-role-badge"><?= e($candRole) ?></span>
                        </div>
                        <div class="spotlight-meta">
                            <span><i class="fas fa-briefcase"></i> <?= e($candExp) ?></span>
                            <span><i class="fas fa-phone-alt"></i> <?= e($candMobile) ?></span>
                            <span><i class="fas fa-envelope"></i> <?= e($candEmail) ?></span>
                        </div>
                    </div>
                </div>

                <div class="spotlight-skills hide-on-mobile">
                    <?php if (!empty($skills)): ?>
                        <?php $skillSlice = array_slice($skills, 0, 5); ?>
                        <?php foreach ($skillSlice as $sk): ?>
                            <span class="spotlight-skill-tag"><?= e($sk['skill_name']) ?></span>
                        <?php endforeach; ?>
                        <?php if (count($skills) > 5): ?>
                            <span class="spotlight-skill-tag" style="background:rgba(255,255,255,0.14); color:#ffffff; border-color:rgba(255,255,255,0.28);">+<?= (int)(count($skills) - 5) ?> more</span>
                        <?php endif; ?>
                    <?php endif; ?>
                </div>

                <div class="spotlight-actions">
                    <?php if (!empty($resumeFile)): ?>
                        <a href="<?= e(url('/resume/download/' . basename($resumeFile))) ?>" target="_blank" class="btn-spotlight-resume" title="Open Candidate CV Resume">
                            <i class="fas fa-file-pdf"></i> View Resume
                        </a>
                    <?php endif; ?>
                    <button type="button" class="btn-spotlight-profile" data-csp-click="toggleSidebarTab" data-csp-arg0="profile" title="Open Full Candidate Profile & Notes">
                        <i class="fas fa-id-card"></i> Full Profile &amp; Notes
                    </button>
                </div>
            </div>
        <?php endif; ?>

        <!-- Adaptive Google Meet Grid (Default Mode) -->
        <div id="gridWrapper">
            <div id="conferenceGrid" class="grid-count-1">
                <!-- Local User Tile (Always Available) -->
                <div class="participant-tile" id="tile_local">
                    <video id="video_local" class="participant-video mirrored" autoplay playsinline muted style="display:none;"></video>
                    
                    <div id="avatar_local" class="participant-avatar-card nh-d-flex">
                        <div class="avatar-circle"><?= e(getInitials($currentUserName)) ?></div>
                        <div class="avatar-name"><?= e($currentUserName) ?> (You)</div>
                        <div class="avatar-role"><?= e($currentUserRole) ?></div>
                    </div>

                    <div class="tile-name-badge">
                        <i class="fas fa-user-circle"></i>
                        <span><?= e($currentUserName) ?> (You)</span>
                    </div>

                    <div class="tile-mic-badge is-live" id="mic_badge_local">
                        <i class="fas fa-microphone"></i>
                    </div>
                </div>
            </div>
        </div>

        <!-- Spotlight Presentation Stage (Active when someone shares screen) -->
        <div id="presentationStage">
            <div class="presentation-main">
                <div class="presentation-banner">
                    <i class="fas fa-desktop" style="color:#00d9a5;"></i>
                    <span id="presentationBannerText">Presentation Active</span>
                </div>
                <video id="presentationVideo" class="presentation-video" autoplay playsinline></video>
            </div>
            
            <div class="presentation-filmstrip" id="filmstripContainer">
                <!-- Participant tiles are cloned/moved here during presentation -->
            </div>
        </div>

        <!-- Bottom Controls Dock (Google Meet Style) -->
        <div class="meeting-dock-bar">
            <!-- Mic Toggle -->
            <button type="button" id="btnToggleMic" class="dock-btn" title="Turn Microphone On / Off" aria-label="Turn Microphone On / Off">
                <i class="fas fa-microphone"></i>
            </button>
            
            <!-- Camera Toggle (Starts OFF by default) -->
            <button type="button" id="btnToggleCam" class="dock-btn is-off" title="Turn Camera On / Off" aria-label="Turn Camera On / Off">
                <i class="fas fa-video-slash"></i>
            </button>
            
            <!-- Share Screen -->
            <button type="button" id="btnShareScreen" class="dock-btn" title="Share Screen / Stop Sharing" aria-label="Share Screen / Stop Sharing">
                <i class="fas fa-desktop"></i>
            </button>
            
            <div class="dock-divider" style="width: 1px; height: 28px; background: rgba(255,255,255,0.15); margin: 0 4px;"></div>
            
            <!-- People List Tab Toggle -->
            <button type="button" id="btnPeople" class="dock-btn" data-csp-click="toggleSidebarTab" data-csp-arg0="people" title="Participants List" aria-label="Participants List">
                <i class="fas fa-user-friends"></i>
            </button>

            <!-- Chat Tab Toggle with Real-Time Unread Badge -->
            <button type="button" id="btnChat" class="dock-btn" data-csp-click="toggleSidebarTab" data-csp-arg0="chat" title="In-Call Chat" aria-label="In-Call Chat">
                <i class="fas fa-comment-alt"></i>
                <span id="chatBadge" class="chat-unread-badge" style="display:none;">0</span>
            </button>

            <?php if ($isRecruiter): ?>
                <!-- Candidate Profile Tab Toggle -->
                <button type="button" id="btnProfile" class="dock-btn" data-csp-click="toggleSidebarTab" data-csp-arg0="profile" title="Candidate Profile & Resume" aria-label="Candidate Profile &amp; Resume">
                    <i class="fas fa-id-card"></i>
                </button>

                <!-- Evaluation Notes Toggle -->
                <button type="button" id="btnNotes" class="dock-btn" data-csp-click="toggleSidebarTab" data-csp-arg0="notes" title="Interviewer Private Notes" aria-label="Interviewer Private Notes">
                    <i class="fas fa-sticky-note"></i>
                </button>
            <?php endif; ?>

            <!-- Info Tab Toggle -->
            <button type="button" id="btnInfo" class="dock-btn" data-csp-click="toggleSidebarTab" data-csp-arg0="info" title="Meeting Information" aria-label="Meeting Information">
                <i class="fas fa-info-circle"></i>
            </button>

            <!-- Leave Call -->
            <button type="button" id="btnLeaveCall" class="dock-leave-btn" title="Leave Conference">
                <i class="fas fa-phone-slash"></i>
                <span>Leave</span>
            </button>
        </div>
    </div>

    <!-- Right Collapsible Sidebar -->
    <div id="sidebarPanel">
        <!-- Sidebar Header Tabs -->
        <div class="sidebar-header">
            <div class="sidebar-tabs">
                <button type="button" id="tabBtn_chat" class="sidebar-tab-btn active" data-csp-click="switchSidebarTab" data-csp-arg0="chat">
                    <i class="fas fa-comment-alt"></i> Chat
                </button>
                <button type="button" id="tabBtn_people" class="sidebar-tab-btn" data-csp-click="switchSidebarTab" data-csp-arg0="people">
                    <i class="fas fa-user-friends"></i> People
                </button>
                <?php if ($isRecruiter): ?>
                    <button type="button" id="tabBtn_profile" class="sidebar-tab-btn" data-csp-click="switchSidebarTab" data-csp-arg0="profile">
                        <i class="fas fa-id-card"></i> Candidate
                    </button>
                    <button type="button" id="tabBtn_notes" class="sidebar-tab-btn" data-csp-click="switchSidebarTab" data-csp-arg0="notes">
                        <i class="fas fa-sticky-note"></i> Notes
                    </button>
                <?php endif; ?>
                <button type="button" id="tabBtn_info" class="sidebar-tab-btn" data-csp-click="switchSidebarTab" data-csp-arg0="info">
                    <i class="fas fa-info-circle"></i> Info
                </button>
            </div>
            <button type="button" class="sidebar-close-btn" data-csp-click="closeSidebar" aria-label="Close">&times;</button>
        </div>

        <!-- 1. Chat Content Pane -->
        <div id="pane_chat" class="sidebar-content-pane active">
            <div id="chatLog">
                <div style="font-size:11px; color:rgba(255,255,255,0.4); text-align:center; padding:6px 0;">
                    Messages in this meeting are secure and end-to-end synced.
                </div>
            </div>
            <div class="chat-input-row">
                <input type="text" id="chatInput" placeholder="Send a message to everyone..." data-csp-keydown="sendChatMessage" data-csp-enter="1">
                <button type="button" class="btn-chat-send" data-csp-click="sendChatMessage" title="Send Message" aria-label="Send Message">
                    <i class="fas fa-paper-plane"></i>
                </button>
            </div>
        </div>

        <!-- 2. People Content Pane (With Host Mute/Kick Controls) -->
        <div id="pane_people" class="sidebar-content-pane">
            <h4 style="font-size:13px; margin:0 0 12px; color:rgba(255,255,255,0.7);">In this meeting (<span id="peopleCountText">1</span>)</h4>
            <div id="peopleListContainer">
                <!-- Local User in list -->
                <div class="people-item">
                    <div class="nh-d-flex nh-ai-center nh-gap-10">
                        <div class="people-avatar"><?= e(getInitials($currentUserName)) ?></div>
                        <div>
                            <div class="nh-fs-13 nh-fw-600 nh-c-white"><?= e($currentUserName) ?> (You)</div>
                            <div style="font-size:11px; color:rgba(255,255,255,0.5);"><?= e($currentUserRole) ?></div>
                        </div>
                    </div>
                    <span style="font-size:12px; color:#00d9a5;"><i class="fas fa-microphone"></i></span>
                </div>
            </div>
        </div>

        <!-- 3. Recruiter Candidate Profile & Resume Pane -->
        <?php if ($isRecruiter): ?>
        <div id="pane_profile" class="sidebar-content-pane">
            <div class="cand-profile-card">
                <div class="cand-header-row">
                    <div class="cand-avatar-lg">
                        <?= e(getInitials($candidateUser['full_name'] ?? $interview['seeker_name'])) ?>
                    </div>
                    <div class="cand-name-title">
                        <h3><?= e($candidateUser['full_name'] ?? $interview['seeker_name']) ?></h3>
                        <p><?= e($profile['profile_headline'] ?? 'Candidate / Jobseeker') ?></p>
                    </div>
                </div>

                <div class="cand-meta-list">
                    <div class="cand-meta-item">
                        <i class="fas fa-envelope"></i>
                        <span><?php $cEmail = $candidateUser['email'] ?? ($interview['seeker_email'] ?? ''); if (!empty($cEmail)): ?><a href="mailto:<?= e($cEmail) ?>" class="nh-c-inherit nh-td-none"><?= e($cEmail) ?></a><?php else: ?>Not provided<?php endif; ?></span>
                    </div>
                    <div class="cand-meta-item">
                        <i class="fas fa-phone-alt"></i>
                        <span><?php if (!empty($candidateUser['mobile'])): ?><a href="tel:<?= e(preg_replace('/[^0-9+]/', '', $candidateUser['mobile'])) ?>" class="nh-c-inherit nh-td-none"><?= e($candidateUser['mobile']) ?></a><?php else: ?>Not provided<?php endif; ?></span>
                    </div>
                    <div class="cand-meta-item">
                        <i class="fas fa-map-marker-alt"></i>
                        <span><?= e(($profile['city'] ?? '') . (!empty($profile['city']) && !empty($profile['state']) ? ', ' : '') . ($profile['state'] ?? '')) ?: 'Location not specified' ?></span>
                    </div>
                    <div class="cand-meta-item">
                        <i class="fas fa-briefcase"></i>
                        <span>Experience: <?= !empty($profile['total_experience_years']) ? e($profile['total_experience_years']) . ' Years' : 'Fresher / Entry' ?></span>
                    </div>
                </div>

                <?php 
                $resumeFile = $interview['resume_path'] ?? ($profile['resume_path'] ?? null); 
                if ($resumeFile): 
                ?>
                    <a href="<?= e(url('/resume/download/' . rawurlencode(basename((string)$resumeFile)))) ?>" target="_blank" class="btn-resume-view">
                        <i class="fas fa-file-pdf"></i> View / Download Candidate Resume CV
                    </a>
                <?php else: ?>
                    <div style="font-size:11.5px; color:rgba(255,255,255,0.4); text-align:center; padding:6px; background:rgba(0,0,0,0.2); border-radius:8px;">
                        <i class="fas fa-info-circle"></i> No PDF resume uploaded on profile
                    </div>
                <?php endif; ?>
            </div>

            <!-- Key Skills -->
            <h5 style="font-size:12px; color:rgba(255,255,255,0.7); margin:0 0 8px;">Key Candidate Skills</h5>
            <div class="cand-skills-wrap">
                <?php if (!empty($skills)): ?>
                    <?php foreach ($skills as $s): ?>
                        <span class="cand-skill-pill">
                            <?= e($s['skill_name']) ?>
                            <?php if (!empty($s['proficiency_level'])): ?>
                                <small>&bull; <?= e(ucfirst($s['proficiency_level'])) ?></small>
                            <?php endif; ?>
                        </span>
                    <?php endforeach; ?>
                <?php else: ?>
                    <span style="font-size:11.5px; color:rgba(255,255,255,0.4);">No verified skills tagged.</span>
                <?php endif; ?>
            </div>

            <!-- Education -->
            <?php if (!empty($education)): ?>
            <h5 style="font-size:12px; color:rgba(255,255,255,0.7); margin:8px 0;">Education</h5>
            <?php foreach ($education as $ed): ?>
                <div class="cand-edu-item">
                    <strong><?= e($ed['degree'] . ($ed['field_of_study'] ? ' in ' . $ed['field_of_study'] : '')) ?></strong>
                    <span><?= e($ed['institution']) ?> &bull; <?= e($ed['year_of_passing']) ?></span>
                </div>
            <?php endforeach; ?>
            <?php endif; ?>

            <div class="nh-mt-16">
                <button type="button" class="btn-open-notes-action" data-csp-click="switchSidebarTab" data-csp-arg0="notes" title="Open Private Evaluation Notes">
                    <i class="fas fa-pen-fancy"></i> Write Candidate Notes &amp; Rating
                </button>
            </div>
        </div>

        <!-- 4. Recruiter Private Notes Pane -->
        <div id="pane_notes" class="sidebar-content-pane">
            <div class="nh-d-flex nh-jc-between nh-ai-center nh-mb-8">
                <h4 class="nh-fs-13 nh-m-0 nh-c-white"><i class="fas fa-edit"></i> Private Evaluation Notes</h4>
                <span id="notesSaveStatus" class="notes-save-status"><i class="fas fa-check"></i> Saved</span>
            </div>
            <p style="font-size:11px; color:rgba(255,255,255,0.5); margin:0 0 12px;">
                Your scratchpad notes are private and automatically saved to the database.
            </p>
            <textarea id="recruiterNotesText" class="notes-editor" placeholder="Record candidate observations, strengths, technical responses, rating..."><?= e($interview['notes'] ?? '') ?></textarea>
            
            <div class="nh-d-flex nh-jc-end nh-mt-10">
                <button type="button" class="btn-notes-save" data-csp-click="saveRecruiterNotes" data-csp-arg0="true" data-csp-arg0-type="bool">
                    <i class="fas fa-save"></i> Save Notes
                </button>
            </div>
        </div>
        <?php endif; ?>

        <!-- 5. Meeting Info Pane -->
        <div id="pane_info" class="sidebar-content-pane">
            <h4 class="nh-fs-13 nh-mb-12 nh-c-white">Joining Information</h4>
            <div style="background:rgba(255,255,255,0.04); border:1px solid rgba(255,255,255,0.08); border-radius:12px; padding:12px; font-size:12px; line-height:1.5;">
                <p class="nh-mb-8"><strong>Position:</strong> <?= e($interview['job_title']) ?></p>
                <p class="nh-mb-8"><strong>Company:</strong> <?= e($interview['company_name'] ?? 'N/A') ?></p>
                <p class="nh-mb-8"><strong>Scheduled By:</strong> <?= e($interview['recruiter_name']) ?></p>
                <p class="nh-mb-12"><strong>Candidate:</strong> <?= e($interview['seeker_name']) ?></p>
                
                <?php if ($isRecruiter): ?>
                <button type="button" class="btn-info-invite" data-csp-click="openInviteModal">
                    <i class="fas fa-user-plus"></i> Invite Panelists (Email or Link)
                </button>
                <?php endif; ?>
                <?php if (!class_exists('CalendarInviteService') || CalendarInviteService::isIcsAttachmentEnabled()): ?>
                <a href="<?= e(url('/interview/room/' . e($interview['room_token'] ?? ('id-' . (int)$interview['id'])) . '/calendar.ics')) ?>" class="btn-info-invite nh-d-flex nh-ai-center nh-jc-center nh-gap-6 nh-mt-8 nh-td-none">
                    <i class="fas fa-calendar-plus"></i> Download Calendar Invite (.ics)
                </a>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>


<?php require __DIR__ . '/partials/room_modals.php'; ?>

<!-- PeerJS SDK for Real-time WebRTC Mesh Connection (Self-hosted Pinned 1.5.4 Release) -->
<script nonce="<?= cspNonce() ?>" src="<?= asset('js/libs/peerjs.min.js') ?>" integrity="sha384-PNiGEU1IFdYp3YTcdWbSDx9vDRTE9zHQ/oDoKSDtOy1gYU/u9xuIzYcmk8A1aj3v" defer></script>


<?php require __DIR__ . '/partials/room_script.php'; ?>
