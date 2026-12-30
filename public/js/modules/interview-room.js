/* NexHire WebRTC Interview Room Client (externalized for caching & lean HTML) */
(function () {
    'use strict';
    const CFG = window.__NEXHIRE_ROOM_CFG__ || {};
// ==========================================================================
// SESSION & ROOM CONFIGURATION
// ==========================================================================
const roomToken = String(CFG.roomToken || "");
const currentUserId = Number(CFG.currentUserId || 0);
const currentUserName = String(CFG.currentUserName || "");
const currentUserRole = String(CFG.currentUserRole || "");
const isRecruiter = Boolean(CFG.isRecruiter);
const isSeeker = Boolean(CFG.isSeeker);
const CSRF_TOKEN_NAME = String(CFG.csrfTokenName || 'csrf_token');
const CSRF_TOKEN = String(CFG.csrfToken || '');
const DYNAMIC_ICE_SERVERS = Array.isArray(CFG.iceServers) && CFG.iceServers.length ? CFG.iceServers : [{ urls: 'stun:stun.l.google.com:19302' }];

// Unique peer ID for this tab session (PeerJS IDs require alphanumeric segments separated by single underscores/hyphens)
const safeRoomPrefix = roomToken.replace(/[^a-zA-Z0-9]/g, '').substring(0, 8) || 'room';
const myPeerId = 'nex_' + safeRoomPrefix + '_' + currentUserId + '_' + Math.random().toString(36).substring(2, 7);

// Media & Connection States
let localStream = null;
let screenStream = null;
let isCamOn = false; // Camera is OFF by default; enabled only when user explicitly clicks button
let isMicOn = true;
let isSharingScreen = false;
let peer = null;

// Active mesh connections: { [peerId]: { call, dataConn, stream, name, role, isCamOn, isMicOn } }
const peers = {};

// Presentation Spotlight state
let activePresenter = null;

// Real-Time Unread Chat Counter
let unreadChatCount = 0;

// Persistent Call Duration Timer (synced with database start timestamp)
const serverStartedAtMs = Number(CFG.serverStartedAtMs || 0);
const localKey = 'nexhire_room_start_' + roomToken;
const localSaved = parseInt(localStorage.getItem(localKey) || '0', 10);
let meetingStartTime = serverStartedAtMs;

if (localSaved > 0 && localSaved < meetingStartTime) {
    meetingStartTime = localSaved;
} else if (meetingStartTime > 0) {
    localStorage.setItem(localKey, meetingStartTime.toString());
}

let callSeconds = Math.max(0, Math.floor((Date.now() - meetingStartTime) / 1000));
let timerInterval = null;

// Guarantee layout suppression immediately in DOM
try {
    document.querySelectorAll('.navbar, .sidebar, #sidebar, .nav-toggle, #sidebarCollapseBtn').forEach(el => {
        el.style.setProperty('display', 'none', 'important');
    });
} catch(e) {
    if (window.debugMode || window.NEXHIRE_DEBUG) { console.debug("Layout suppression note:", e); }
}

// ==========================================================================
// 1. PRE-JOIN GREEN ROOM SETUP & MEDIA INITIALIZATION
// ==========================================================================
let prejoinStream = null;
let prejoinCamOn = false;
let prejoinMicOn = true;
let isConferenceStarted = false;

// Prejoin toggle camera preview button
const prejoinToggleCamBtn = document.getElementById('prejoinToggleCam');
const prejoinToggleMicBtn = document.getElementById('prejoinToggleMic');
const prejoinVideoEl = document.getElementById('prejoinVideo');
const prejoinAvatarEl = document.getElementById('prejoinAvatar');
const prejoinStatusText = document.getElementById('prejoinCamStatusText');

if (prejoinToggleCamBtn) {
    prejoinToggleCamBtn.addEventListener('click', async () => {
        if (!prejoinCamOn) {
            try {
                const stream = await navigator.mediaDevices.getUserMedia({
                    video: { width: { ideal: 1280 }, height: { ideal: 720 } },
                    audio: false
                });
                prejoinStream = stream;
                if (prejoinVideoEl) {
                    prejoinVideoEl.srcObject = stream;
                    prejoinVideoEl.style.display = 'block';
                }
                if (prejoinAvatarEl) prejoinAvatarEl.style.display = 'none';
                prejoinCamOn = true;
                prejoinToggleCamBtn.classList.remove('is-off');
                prejoinToggleCamBtn.innerHTML = '<i class="fas fa-video"></i>';
                if (prejoinStatusText) {
                    prejoinStatusText.innerHTML = '<i class="fas fa-video" style="color:#00d9a5;"></i> Camera is ON (Preview)';
                }
            } catch(e) {
                if (window.debugMode) { console.warn('Prejoin camera test error:', e); }
                alert("Camera permission not granted or webcam device is unavailable.");
            }
        } else {
            // Turn off preview camera
            if (prejoinStream) {
                prejoinStream.getVideoTracks().forEach(t => { t.enabled = false; t.stop(); });
                prejoinStream = null;
            }
            if (prejoinVideoEl) {
                prejoinVideoEl.srcObject = null;
                prejoinVideoEl.style.display = 'none';
            }
            if (prejoinAvatarEl) prejoinAvatarEl.style.display = 'flex';
            prejoinCamOn = false;
            prejoinToggleCamBtn.classList.add('is-off');
            prejoinToggleCamBtn.innerHTML = '<i class="fas fa-video-slash"></i>';
            if (prejoinStatusText) {
                prejoinStatusText.innerHTML = '<i class="fas fa-video-slash"></i> Camera is OFF';
            }
        }
    });
}

if (prejoinToggleMicBtn) {
    prejoinToggleMicBtn.addEventListener('click', () => {
        prejoinMicOn = !prejoinMicOn;
        prejoinToggleMicBtn.classList.toggle('is-off', !prejoinMicOn);
        prejoinToggleMicBtn.innerHTML = prejoinMicOn ? '<i class="fas fa-microphone"></i>' : '<i class="fas fa-microphone-slash"></i>';
    });
}

// User enters room from Pre-join modal (Camera OFF by default unless explicitly chosen)
async function enterRoom(wantsCam) {
    if (isConferenceStarted) return;
    isConferenceStarted = true;

    const modal = document.getElementById('preJoinModal');
    if (modal) modal.style.display = 'none';
    const appEl = document.getElementById('conferenceApp');
    if (appEl) {
        appEl.removeAttribute('inert');
        appEl.removeAttribute('aria-hidden');
    }

    let videoStreamToUse = null;

    if (wantsCam) {
        if (prejoinCamOn && prejoinStream && prejoinStream.getVideoTracks().length > 0) {
            videoStreamToUse = prejoinStream;
        } else {
            try {
                videoStreamToUse = await navigator.mediaDevices.getUserMedia({
                    video: { width: { ideal: 1280 }, height: { ideal: 720 } },
                    audio: false
                });
            } catch(e) {
                if (window.debugMode) { console.warn('Camera request on entry failed:', e); }
                showRoomToast("Camera access unavailable. Joining with camera OFF.");
                wantsCam = false;
            }
        }
    } else {
        // Stop any prejoin preview tracks immediately so webcam hardware light is 100% OFF
        if (prejoinStream) {
            prejoinStream.getVideoTracks().forEach(t => { t.enabled = false; t.stop(); });
            prejoinStream = null;
        }
        wantsCam = false;
    }

    await initConference(wantsCam, prejoinMicOn, videoStreamToUse);

    // If recruiter on desktop, automatically open Candidate Profile & Notes drawer by default
    if (isRecruiter && window.innerWidth >= 1024) {
        setTimeout(() => {
            openSidebar('profile');
        }, 350);
    }
}

async function initConference(wantsCam = false, wantsMic = true, existingVideoStream = null) {
    isCamOn = !!wantsCam;
    isMicOn = !!wantsMic;

    // 1. Microphone setup (only requested if user enabled mic)
    let audioStream = null;
    if (isMicOn) {
        try {
            audioStream = await navigator.mediaDevices.getUserMedia({ video: false, audio: true });
        } catch (errAudio) {
            if (window.debugMode) { console.warn('Microphone access not granted on entrance:', errAudio); }
            isMicOn = false;
        }
    }

    // 2. Assemble localStream with strict camera privacy
    if (isCamOn && existingVideoStream) {
        localStream = existingVideoStream;
        if (audioStream) {
            audioStream.getAudioTracks().forEach(t => localStream.addTrack(t));
        } else {
            const empty = createEmptySafeStream();
            localStream.addTrack(empty.getAudioTracks()[0]);
        }
    } else if (audioStream) {
        localStream = audioStream;
    } else {
        localStream = createEmptySafeStream();
    }

    // 3. Attach local preview (shows avatar card since camera is OFF by default)
    updateLocalPreview();
    
    // 4. Connect to PeerJS cloud signaling
    initPeerJS();

    // 5. Start Presence Heartbeat loop
    startHeartbeatLoop();

    // 6. Start Call Timer
    startTimer();

    // 7. Inform user of camera status
    setTimeout(() => {
        if (!isCamOn) {
            showRoomToast("Camera is OFF. Click the camera icon below anytime to turn on your video.");
        } else {
            showRoomToast("Camera is ON");
        }
    }, 1000);
}

function updateLocalPreview() {
    const localVideo = document.getElementById('video_local');
    const localAvatar = document.getElementById('avatar_local');
    const micBadge = document.getElementById('mic_badge_local');

    if (localStream && localStream.getVideoTracks().length > 0 && isCamOn) {
        localVideo.srcObject = localStream;
        localVideo.style.display = 'block';
        localAvatar.style.display = 'none';
    } else {
        localVideo.style.display = 'none';
        localAvatar.style.display = 'flex';
    }

    if (micBadge) {
        micBadge.className = isMicOn ? 'tile-mic-badge is-live' : 'tile-mic-badge is-muted';
        micBadge.innerHTML = isMicOn ? '<i class="fas fa-microphone"></i>' : '<i class="fas fa-microphone-slash"></i>';
    }

    const btnCam = document.getElementById('btnToggleCam');
    if (btnCam) {
        btnCam.classList.toggle('is-off', !isCamOn);
        btnCam.innerHTML = isCamOn ? '<i class="fas fa-video"></i>' : '<i class="fas fa-video-slash"></i>';
    }

    const btnMic = document.getElementById('btnToggleMic');
    if (btnMic) {
        btnMic.classList.toggle('is-muted', !isMicOn);
        btnMic.innerHTML = isMicOn ? '<i class="fas fa-microphone"></i>' : '<i class="fas fa-microphone-slash"></i>';
    }
}

// ==========================================================================
// 2. PEERJS INITIALIZATION & MESH ORCHESTRATION
// ==========================================================================
function initPeerJS() {
    const resolvedIceServers = (Array.isArray(DYNAMIC_ICE_SERVERS) && DYNAMIC_ICE_SERVERS.length > 0)
        ? DYNAMIC_ICE_SERVERS
        : [
            { urls: 'stun:stun.l.google.com:19302' },
            { urls: 'stun:stun1.l.google.com:19302' },
            { urls: 'stun:global.stun.twilio.com:3478' }
        ];
    peer = new Peer(myPeerId, {
        debug: 1,
        config: {
            iceServers: resolvedIceServers,
            iceTransportPolicy: 'all'
        }
    });

    peer.on('open', (id) => {
        if (window.debugMode) { console.log('Joined conference signaling as:', id); }
        triggerHeartbeat();
    });

    peer.on('error', (err) => {
        if (window.debugMode) { console.warn('PeerJS event:', err.type, err); }
    });

    peer.on('disconnected', () => {
        showRoomToast('Connection interrupted — attempting to reconnect...', 'warning', 'fa-wifi');
        setTimeout(() => {
            if (peer && !peer.destroyed && peer.disconnected) {
                try { peer.reconnect(); } catch (e) {}
            }
        }, 1500);
    });

    // Inbound media call from a mesh peer
    peer.on('call', (call) => {
        if (window.debugMode) { console.log('Incoming call from mesh peer:', call.peer); }
        
        // Answer with our stream (webcam, screen share, or safe stream)
        const outbound = getActiveOutboundStream();
        call.answer(outbound);
        
        setupPeerCallHandlers(call);
    });

    // Inbound data connection from a mesh peer (chat, host mute/kick, state sync)
    peer.on('connection', (conn) => {
        if (window.debugMode) { console.log('Data connection established with:', conn.peer); }
        setupDataConnectionHandlers(conn);
    });
}

function getActiveOutboundStream() {
    if (isSharingScreen && screenStream) {
        return screenStream;
    }
    if (localStream) {
        return localStream;
    }
    return createEmptySafeStream();
}

function createEmptySafeStream() {
    const canvas = document.createElement('canvas');
    canvas.width = 320;
    canvas.height = 240;
    const ctx = canvas.getContext('2d');
    ctx.fillStyle = '#151326';
    ctx.fillRect(0, 0, 320, 240);
    const stream = canvas.captureStream(5);
    try {
        const AudioCtx = window.AudioContext || window.webkitAudioContext;
        const ctxA = new AudioCtx();
        const osc = ctxA.createOscillator();
        const dst = osc.connect(ctxA.createMediaStreamDestination());
        osc.start();
        const aTrack = dst.stream.getAudioTracks()[0];
        aTrack.enabled = false;
        return new MediaStream([stream.getVideoTracks()[0], aTrack]);
    } catch(e) {
        return stream;
    }
}

// ==========================================================================
// 3. PRESENCE HEARTBEAT & AUTOMATIC MESH CONNECTION
// ==========================================================================
let heartbeatTimer = null;

function startHeartbeatLoop() {
    triggerHeartbeat();
    heartbeatTimer = setInterval(triggerHeartbeat, 2500);
}

async function triggerHeartbeat() {
    if (!peer || !myPeerId) return;

    try {
        const res = await fetch(CFG.urls.heartbeat, {
            method: 'POST',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
            body: new URLSearchParams({
                csrf_token: CSRF_TOKEN,
                peer_id: myPeerId,
                name: currentUserName,
                participant_name: currentUserName,
                role: currentUserRole,
                participant_role: currentUserRole,
                is_camera_on: isCamOn ? 1 : 0,
                is_mic_on: isMicOn ? 1 : 0,
                is_sharing_screen: isSharingScreen ? 1 : 0
            })
        });

        const data = await res.json();
        if (data.success && Array.isArray(data.participants)) {
            handleRoomParticipantsUpdate(data.participants);
        }
    } catch(err) {
        if (window.debugMode) { console.warn('Heartbeat error:', err); }
    }
}

let isFirstParticipantsUpdate = true;
let previousParticipantsList = [];

function handleRoomParticipantsUpdate(activeParticipants) {
    // 1. Update top bar and people sidebar counts
    const totalCount = activeParticipants.length;
    document.getElementById('participantCountText').innerText = totalCount + (totalCount === 1 ? ' in meeting' : ' in meeting');
    document.getElementById('peopleCountText').innerText = totalCount;

    // 2. Sync People list in sidebar (with host controls)
    updatePeopleSidebarList(activeParticipants);

    // Real-time join / leave toast alerts
    if (!isFirstParticipantsUpdate) {
        const activeIds = activeParticipants.map(p => p.peer_id);
        const prevIds = previousParticipantsList.map(p => p.peer_id);

        // Detect joined
        activeParticipants.forEach(p => {
            if (p.peer_id !== myPeerId && !prevIds.includes(p.peer_id)) {
                showRoomToast(`${p.participant_name} joined the meeting`, 'info', 'fa-user-check');
            }
        });

        // Detect left
        previousParticipantsList.forEach(p => {
            if (p.peer_id !== myPeerId && !activeIds.includes(p.peer_id)) {
                showRoomToast(`${p.participant_name} left the meeting`, 'warning', 'fa-user-times');
            }
        });
    }
    isFirstParticipantsUpdate = false;
    previousParticipantsList = [...activeParticipants];

    // 3. Identify and clean up departed peers
    const activePeerIds = activeParticipants.map(p => p.peer_id);
    for (const pId in peers) {
        if (!activePeerIds.includes(pId)) {
            if (window.debugMode) { console.log('Peer departed from room:', pId); }
            removeParticipantTile(pId);
            if (peers[pId].call) peers[pId].call.close();
            if (peers[pId].dataConn) peers[pId].dataConn.close();
            delete peers[pId];
        }
    }

    // 4. Connect to new mesh peers and guarantee all participant tiles exist immediately
    activeParticipants.forEach(participant => {
        const targetId = participant.peer_id;
        if (targetId === myPeerId) return;

        const pName = participant.participant_name || participant.name || 'Participant';
        const pRole = participant.participant_role || participant.role || 'Attendee';

        // Initialize record if new
        if (!peers[targetId]) {
            peers[targetId] = {
                name: pName,
                role: pRole,
                isCamOn: !!participant.is_camera_on,
                isMicOn: !!participant.is_mic_on,
                isSharingScreen: !!participant.is_sharing_screen,
                call: null,
                dataConn: null,
                stream: null,
                firstSeen: Date.now()
            };
        } else {
            // Update known peer states
            peers[targetId].name = pName;
            peers[targetId].role = pRole;
            peers[targetId].isCamOn = !!participant.is_camera_on;
            peers[targetId].isMicOn = !!participant.is_mic_on;
            peers[targetId].isSharingScreen = !!participant.is_sharing_screen;
        }

        // CRITICAL FIX: Ensure participant's tile is rendered in the conference grid immediately
        addOrUpdateParticipantTile(targetId, pName, pRole, peers[targetId].stream || null);
        updateTileMediaState(targetId);

        // To prevent duplicate call collisions in mesh WebRTC:
        // The peer with alphabetically higher peer_id initiates the connection!
        // Resilient fallback: If 5 seconds have passed without an active call, either peer will initiate.
        const shouldInitiate = (myPeerId > targetId) || (peers[targetId].firstSeen && (Date.now() - peers[targetId].firstSeen > 5000));
        if (shouldInitiate && !peers[targetId].call) {
            connectToMeshPeer(targetId, pName, pRole);
        }
    });

    // Check presenter state
    const currentPresenter = activeParticipants.find(p => p.is_sharing_screen);
    if (currentPresenter) {
        setSpotlightPresenter(currentPresenter.peer_id, currentPresenter.participant_name);
    } else if (activePresenter) {
        clearSpotlightPresentation();
    }

    // Update dynamic grid columns
    adjustGridClass(totalCount);
}

function connectToMeshPeer(targetPeerId, targetName, targetRole) {
    if (window.debugMode) { console.log('Initiating mesh connection to:', targetPeerId, targetName); }
    
    // 1. Media Call
    const outbound = getActiveOutboundStream();
    const call = peer.call(targetPeerId, outbound);
    if (call) {
        peers[targetPeerId].call = call;
        setupPeerCallHandlers(call);
    }

    // 2. Data Connection
    const conn = peer.connect(targetPeerId, { reliable: true });
    if (conn) {
        peers[targetPeerId].dataConn = conn;
        setupDataConnectionHandlers(conn);
    }
}

function setupPeerCallHandlers(call) {
    const peerId = call.peer;
    if (!peers[peerId]) peers[peerId] = {};
    peers[peerId].call = call;

    call.on('stream', (remoteStream) => {
        if (window.debugMode) { console.log('Remote stream received from peer:', peerId); }
        if (peers[peerId]) {
            peers[peerId].stream = remoteStream;
        }
        
        addOrUpdateParticipantTile(peerId, peers[peerId]?.name || 'Participant', peers[peerId]?.role || 'Attendee', remoteStream);

        if (activePresenter === peerId) {
            const pVideo = document.getElementById('presentationVideo');
            if (pVideo) {
                pVideo.srcObject = remoteStream;
                pVideo.play().catch(e => {});
            }
        }
    });

    // Handle dynamic track replacements & ICE restart recovery when connection drops
    if (call.peerConnection) {
        call.peerConnection.addEventListener('iceconnectionstatechange', () => {
            const state = call.peerConnection.iceConnectionState;
            if (state === 'failed' || state === 'disconnected') {
                showRoomToast('Network glitch detected — restarting media connection...', 'warning', 'fa-sync');
                try {
                    if (typeof call.peerConnection.restartIce === 'function') {
                        call.peerConnection.restartIce();
                    }
                } catch (e) {}
            }
        });
        call.peerConnection.ontrack = (event) => {
            if (event.streams && event.streams[0]) {
                const refreshedStream = event.streams[0];
                if (peers[peerId]) {
                    peers[peerId].stream = refreshedStream;
                }
                const tileVid = document.getElementById('video_' + peerId);
                if (tileVid && tileVid.srcObject !== refreshedStream) {
                    tileVid.srcObject = refreshedStream;
                    tileVid.play().catch(e => {});
                }
                updateTileMediaState(peerId);
                if (activePresenter === peerId) {
                    const pVideo = document.getElementById('presentationVideo');
                    if (pVideo && pVideo.srcObject !== refreshedStream) {
                        pVideo.srcObject = refreshedStream;
                        pVideo.play().catch(e => {});
                    }
                }
            }
        };
    }

    call.on('close', () => {
        if (window.debugMode) { console.log('Call closed for peer:', peerId); }
        if (peers[peerId]) {
            peers[peerId].call = null;
            peers[peerId].stream = null;
            updateTileMediaState(peerId);
        }
    });

    call.on('error', (err) => {
        if (window.debugMode) { console.warn('Call error from peer:', peerId, err); }
        if (peers[peerId]) {
            peers[peerId].call = null;
        }
    });
}

function setupDataConnectionHandlers(conn) {
    const peerId = conn.peer;
    if (!peers[peerId]) peers[peerId] = {};
    peers[peerId].dataConn = conn;

    conn.on('data', (data) => {
        if (data.type === 'chat') {
            appendChatMessage(data.sender, data.text, 'received');
        } else if (data.type === 'state_change') {
            if (peers[peerId]) {
                const wasCamOn = peers[peerId].isCamOn;
                const wasMicOn = peers[peerId].isMicOn;
                if (data.isCamOn !== undefined) {
                    peers[peerId].isCamOn = !!data.isCamOn;
                    if (wasCamOn !== undefined && wasCamOn !== !!data.isCamOn) {
                        showRoomToast(`${peers[peerId].name || 'Participant'} turned camera ${data.isCamOn ? 'ON' : 'OFF'}`, data.isCamOn ? 'info' : 'warning', data.isCamOn ? 'fa-video' : 'fa-video-slash');
                    }
                }
                if (data.isMicOn !== undefined) {
                    peers[peerId].isMicOn = !!data.isMicOn;
                    if (wasMicOn !== undefined && wasMicOn !== !!data.isMicOn) {
                        showRoomToast(`${peers[peerId].name || 'Participant'} ${data.isMicOn ? 'unmuted' : 'muted'} microphone`, data.isMicOn ? 'info' : 'warning', data.isMicOn ? 'fa-microphone' : 'fa-microphone-slash');
                    }
                }
                updateTileMediaState(peerId);
            }
        } else if (data.type === 'screen_share_start') {
            if (window.debugMode) { console.log('Received real-time screen_share_start from:', data.presenterId, data.presenterName); }
            if (peers[peerId]) {
                peers[peerId].isSharingScreen = true;
            }
            setSpotlightPresenter(data.presenterId, data.presenterName);
            showRoomToast(`${data.presenterName} started presenting their screen`, 'info', 'fa-desktop');
        } else if (data.type === 'screen_share_stop') {
            if (window.debugMode) { console.log('Received real-time screen_share_stop from:', peerId); }
            if (peers[peerId]) {
                peers[peerId].isSharingScreen = false;
            }
            clearSpotlightPresentation();
            showRoomToast(`${peers[peerId]?.name || 'Presenter'} stopped sharing screen`, 'info', 'fa-desktop');
        } else if (data.type === 'host_mute_command') {
            // Muted remotely by the host
            if (isMicOn && localStream) {
                localStream.getAudioTracks().forEach(t => t.enabled = false);
                isMicOn = false;
                updateLocalPreview();
                broadcastStateChange({ isMicOn: false });
                triggerHeartbeat();
                showRoomToast("Your microphone was muted by the host.", 'warning', 'fa-microphone-slash');
            }
        } else if (data.type === 'host_kick_command') {
            // Removed from the meeting by the host
            alert("You have been removed from this interview meeting by the host.");
            cleanupAndExit();
            window.location.href = isSeeker ? CFG.urls.seekerApps : CFG.urls.dashboard;
        } else if (data.type === 'meeting_ended') {
            // Meeting concluded by host for everyone
            showRoomToast("The host has ended this interview meeting.", 'warning', 'fa-phone-slash');
            cleanupAndExit();
            setTimeout(() => {
                window.location.href = CFG.urls.roomUrl;
            }, 1000);
        }
    });
}

// ==========================================================================
// 4. DYNAMIC GRID TILE GENERATOR & UI SYNCHRONIZATION
// ==========================================================================
function addOrUpdateParticipantTile(peerId, name, role, stream) {
    let tile = document.getElementById('tile_' + peerId);
    const grid = document.getElementById('conferenceGrid');
    if (!grid) return;

    if (!tile) {
        tile = document.createElement('div');
        tile.className = 'participant-tile';
        const safePeerId = String(peerId || '').replace(/[^a-zA-Z0-9_-]/g, '');
        tile.id = 'tile_' + safePeerId;
        const vid = document.createElement('video');
        vid.id = 'video_' + safePeerId;
        vid.className = 'participant-video';
        vid.autoplay = true;
        vid.playsInline = true;
        vid.style.display = 'none';
        const avatarCard = document.createElement('div');
        avatarCard.id = 'avatar_' + safePeerId;
        avatarCard.className = 'participant-avatar-card';
        avatarCard.style.display = 'flex';
        const circle = document.createElement('div');
        circle.className = 'avatar-circle';
        circle.textContent = getInitialsFromName(name);
        const nameEl = document.createElement('div');
        nameEl.className = 'avatar-name';
        nameEl.textContent = name || '';
        const roleEl = document.createElement('div');
        roleEl.className = 'avatar-role';
        roleEl.textContent = role || '';
        avatarCard.append(circle, nameEl, roleEl);
        const nameBadge = document.createElement('div');
        nameBadge.className = 'tile-name-badge';
        const userIcon = document.createElement('i');
        userIcon.className = 'fas fa-user-circle';
        const badgeName = document.createElement('span');
        badgeName.textContent = name || '';
        nameBadge.append(userIcon, document.createTextNode(' '), badgeName);
        const micBadge = document.createElement('div');
        micBadge.className = 'tile-mic-badge is-live';
        micBadge.id = 'mic_badge_' + safePeerId;
        const micIcon = document.createElement('i');
        micIcon.className = 'fas fa-microphone';
        micBadge.appendChild(micIcon);
        tile.append(vid, avatarCard, nameBadge, micBadge);

        grid.appendChild(tile);
    } else {
        const avatarCircle = tile.querySelector('.avatar-circle');
        if (avatarCircle && name) avatarCircle.textContent = getInitialsFromName(name);
        const avatarName = tile.querySelector('.avatar-name');
        if (avatarName && name) avatarName.textContent = name;
        const avatarRole = tile.querySelector('.avatar-role');
        if (avatarRole && role) avatarRole.textContent = role;
        const badgeSpan = tile.querySelector('.tile-name-badge span');
        if (badgeSpan && name) badgeSpan.textContent = name;
    }

    const videoEl = document.getElementById('video_' + peerId);
    if (videoEl && stream && videoEl.srcObject !== stream) {
        videoEl.srcObject = stream;
        videoEl.play().catch(e => { if (window.debugMode || window.NEXHIRE_DEBUG) { console.warn('Remote video play:', e); } });
    }

    updateTileMediaState(peerId);
    adjustGridClass(grid.children.length);
}

function removeParticipantTile(peerId) {
    const tile = document.getElementById('tile_' + peerId);
    if (tile) tile.remove();
    const grid = document.getElementById('conferenceGrid');
    if (grid) adjustGridClass(grid.children.length);
}

function updateTileMediaState(peerId) {
    const isPeerCamOn = (peerId === 'local') ? isCamOn : (peers[peerId] ? !!peers[peerId].isCamOn : false);
    const isPeerMicOn = (peerId === 'local') ? isMicOn : (peers[peerId] ? !!peers[peerId].isMicOn : false);

    const videoEl = document.getElementById('video_' + peerId);
    const avatarEl = document.getElementById('avatar_' + peerId);
    const micBadge = document.getElementById('mic_badge_' + peerId);

    if (videoEl && avatarEl) {
        const hasLiveVideo = videoEl.srcObject && 
            typeof videoEl.srcObject.getVideoTracks === 'function' &&
            videoEl.srcObject.getVideoTracks().length > 0 &&
            videoEl.srcObject.getVideoTracks().some(t => t.enabled && t.readyState === 'live');

        if (isPeerCamOn && hasLiveVideo) {
            videoEl.style.display = 'block';
            avatarEl.style.display = 'none';
        } else {
            videoEl.style.display = 'none';
            avatarEl.style.display = 'flex';
        }
    }

    if (micBadge) {
        micBadge.className = isPeerMicOn ? 'tile-mic-badge is-live' : 'tile-mic-badge is-muted';
        micBadge.innerHTML = isPeerMicOn ? '<i class="fas fa-microphone"></i>' : '<i class="fas fa-microphone-slash"></i>';
    }
}

function adjustGridClass(count) {
    const grid = document.getElementById('conferenceGrid');
    if (!grid) return;
    
    grid.className = '';
    const safeCount = Math.min(Math.max(count, 1), 10);
    grid.classList.add('grid-count-' + safeCount);
}

function getInitialsFromName(name) {
    if (!name) return 'U';
    const parts = name.trim().split(' ');
    if (parts.length >= 2) {
        return (parts[0][0] + parts[1][0]).toUpperCase();
    }
    return name.substring(0, 2).toUpperCase();
}

// ==========================================================================
// 5. GOOGLE MEET SCREEN SHARING & SPOTLIGHT STAGE
// ==========================================================================
document.getElementById('btnShareScreen').addEventListener('click', async function() {
    if (isSharingScreen) {
        stopScreenSharing();
        return;
    }

    try {
        const displayStream = await navigator.mediaDevices.getDisplayMedia({
            video: { cursor: "always" },
            audio: true
        });

        screenStream = displayStream;
        const screenVideoTrack = screenStream.getVideoTracks()[0];
        isSharingScreen = true;

        this.classList.add('is-presenting');
        this.title = "Stop Presenting Screen";

        // Replace track across all mesh peer connections
        broadcastTrackReplacement(screenVideoTrack);

        // Enter Spotlight presentation mode locally
        setSpotlightPresenter(myPeerId, currentUserName + ' (You)', displayStream);

        // Instantly notify peers via WebRTC data channel
        broadcastDataMessage({
            type: 'screen_share_start',
            presenterId: myPeerId,
            presenterName: currentUserName
        });

        showRoomToast("You are now presenting your screen", 'info', 'fa-desktop');

        // Native browser stop button handler
        screenVideoTrack.onended = () => {
            stopScreenSharing();
        };

        // Notify peers via heartbeat
        triggerHeartbeat();

    } catch (err) {
        if (window.debugMode) { console.warn('Screen share cancelled or failed:', err); }
    }
});

function stopScreenSharing() {
    if (!isSharingScreen && !screenStream) return;

    isSharingScreen = false;
    if (screenStream) {
        screenStream.getTracks().forEach(t => t.stop());
        screenStream = null;
    }

    const shareBtn = document.getElementById('btnShareScreen');
    if (shareBtn) {
        shareBtn.classList.remove('is-presenting');
        shareBtn.title = "Share Screen";
    }

    // Revert track across mesh peers to webcam
    const camTrack = (localStream && localStream.getVideoTracks().length > 0)
        ? localStream.getVideoTracks()[0]
        : null;
    
    broadcastTrackReplacement(camTrack);

    // Clear spotlight mode locally
    clearSpotlightPresentation();

    // Instantly notify peers via WebRTC data channel
    broadcastDataMessage({
        type: 'screen_share_stop'
    });

    showRoomToast("You stopped presenting your screen", 'info', 'fa-desktop');

    // Trigger heartbeat update
    triggerHeartbeat();
}

function broadcastDataMessage(payload) {
    for (const pId in peers) {
        if (peers[pId].dataConn && peers[pId].dataConn.open) {
            try {
                peers[pId].dataConn.send(payload);
            } catch(e) {
                if (window.debugMode) { console.warn('Error broadcasting data message to peer:', pId, e); }
            }
        }
    }
}

function broadcastTrackReplacement(newVideoTrack) {
    const trackToSend = newVideoTrack || createEmptySafeStream().getVideoTracks()[0];

    for (const pId in peers) {
        const peerRecord = peers[pId];
        if (peerRecord.call && peerRecord.call.peerConnection) {
            try {
                const senders = peerRecord.call.peerConnection.getSenders();
                const vSender = senders.find(s => s.track && s.track.kind === 'video');
                if (vSender && trackToSend) {
                    vSender.replaceTrack(trackToSend);
                }
            } catch(e) {
                if (window.debugMode) { console.warn('Track replacement error for peer:', pId, e); }
            }
        }
    }
}

function setSpotlightPresenter(presenterId, presenterName, stream = null) {
    activePresenter = presenterId;

    const gridWrapper = document.getElementById('gridWrapper');
    const stage = document.getElementById('presentationStage');
    const pVideo = document.getElementById('presentationVideo');
    const pBanner = document.getElementById('presentationBannerText');

    if (gridWrapper) gridWrapper.style.display = 'none';
    if (stage) stage.style.display = 'flex';
    if (pBanner) pBanner.innerText = presenterName + ' is presenting';

    if (pVideo) {
        if (stream) {
            pVideo.srcObject = stream;
        } else if (presenterId === myPeerId && screenStream) {
            pVideo.srcObject = screenStream;
        } else if (peers[presenterId] && peers[presenterId].stream) {
            pVideo.srcObject = peers[presenterId].stream;
        }
        pVideo.play().catch(e => {});
    }
}

function clearSpotlightPresentation() {
    activePresenter = null;

    const gridWrapper = document.getElementById('gridWrapper');
    const stage = document.getElementById('presentationStage');
    const pVideo = document.getElementById('presentationVideo');

    if (pVideo) pVideo.srcObject = null;
    if (stage) stage.style.display = 'none';
    if (gridWrapper) gridWrapper.style.display = 'flex';
}

// ==========================================================================
// 6. CAMERA & MICROPHONE CONTROLS
// ==========================================================================
document.getElementById('btnToggleCam').addEventListener('click', async function() {
    if (!isCamOn) {
        // Turning camera ON: check for live track or request new camera stream
        const liveVideoTrack = localStream ? localStream.getVideoTracks().find(t => t.readyState === 'live') : null;
        if (liveVideoTrack) {
            liveVideoTrack.enabled = true;
            isCamOn = true;
            updateLocalPreview();
            if (!isSharingScreen) broadcastTrackReplacement(liveVideoTrack);
            broadcastStateChange({ isCamOn: true });
            triggerHeartbeat();
            showRoomToast("Camera turned ON");
            return;
        }

        try {
            const camStream = await navigator.mediaDevices.getUserMedia({
                video: { width: { ideal: 1280 }, height: { ideal: 720 } },
                audio: false
            });
            const newTrack = camStream.getVideoTracks()[0];

            if (localStream) {
                localStream.getVideoTracks().forEach(t => { localStream.removeTrack(t); t.stop(); });
                localStream.addTrack(newTrack);
            } else {
                localStream = camStream;
            }

            isCamOn = true;
            updateLocalPreview();
            if (!isSharingScreen) broadcastTrackReplacement(newTrack);
            broadcastStateChange({ isCamOn: true });
            triggerHeartbeat();
            showRoomToast("Camera turned ON");

            newTrack.onended = () => {
                isCamOn = false;
                updateLocalPreview();
                if (!isSharingScreen) broadcastTrackReplacement(null);
                broadcastStateChange({ isCamOn: false });
                triggerHeartbeat();
            };
        } catch(err) {
            if (window.debugMode) { console.warn('Camera permission denied or device error:', err); }
            alert("Camera permission not granted or webcam device is unavailable.");
        }
    } else {
        // Turning camera OFF: stop video tracks to turn off hardware camera light
        isCamOn = false;
        if (localStream) {
            localStream.getVideoTracks().forEach(t => {
                t.enabled = false;
                t.stop();
                localStream.removeTrack(t);
            });
        }
        updateLocalPreview();
        if (!isSharingScreen) broadcastTrackReplacement(null);
        broadcastStateChange({ isCamOn: false });
        triggerHeartbeat();
        showRoomToast("Camera turned OFF");
    }
});

document.getElementById('btnToggleMic').addEventListener('click', async function() {
    if (!localStream || localStream.getAudioTracks().length === 0) {
        try {
            const newStream = await navigator.mediaDevices.getUserMedia({ audio: true, video: false });
            const newTrack = newStream.getAudioTracks()[0];
            if (localStream) {
                localStream.addTrack(newTrack);
            } else {
                localStream = newStream;
            }
            isMicOn = true;
            updateLocalPreview();
            broadcastStateChange({ isMicOn: true });
            triggerHeartbeat();
        } catch(err) {
            alert("Microphone permission not granted or device unavailable.");
        }
        return;
    }

    isMicOn = !isMicOn;
    localStream.getAudioTracks().forEach(t => t.enabled = isMicOn);
    updateLocalPreview();

    broadcastStateChange({ isMicOn: isMicOn });
    triggerHeartbeat();
});

function broadcastStateChange(stateObj) {
    for (const pId in peers) {
        if (peers[pId].dataConn && peers[pId].dataConn.open) {
            peers[pId].dataConn.send({
                type: 'state_change',
                ...stateObj
            });
        }
    }
}

// ==========================================================================
// 7. IN-ROOM CHAT & REAL-TIME UNREAD COUNTER
// ==========================================================================
function sendChatMessage() {
    const input = document.getElementById('chatInput');
    const text = input.value.trim();
    if (!text) return;

    for (const pId in peers) {
        if (peers[pId].dataConn && peers[pId].dataConn.open) {
            peers[pId].dataConn.send({
                type: 'chat',
                sender: currentUserName,
                text: text
            });
        }
    }

    appendChatMessage("You", text, 'sent');
    input.value = '';
}

function appendChatMessage(sender, text, type) {
    const chatLog = document.getElementById('chatLog');
    const wrapper = document.createElement('div');
    wrapper.style.display = 'flex';
    wrapper.style.flexDirection = 'column';
    wrapper.style.width = '100%';

    const author = document.createElement('span');
    author.className = 'chat-author';
    author.style.alignSelf = (type === 'sent') ? 'flex-end' : 'flex-start';
    author.innerText = sender;

    const bubble = document.createElement('div');
    bubble.className = 'chat-bubble ' + type;
    bubble.innerText = text;

    wrapper.appendChild(author);
    wrapper.appendChild(bubble);
    chatLog.appendChild(wrapper);
    chatLog.scrollTop = chatLog.scrollHeight;

    // Real-time unread message counter handling
    if (type === 'received') {
        const sidebar = document.getElementById('sidebarPanel');
        const isChatCurrentlyOpen = (sidebar.style.display === 'flex' && currentActiveSidebarTab === 'chat');
        if (!isChatCurrentlyOpen) {
            unreadChatCount++;
            const badge = document.getElementById('chatBadge');
            if (badge) {
                badge.innerText = unreadChatCount > 99 ? '99+' : unreadChatCount;
                badge.style.display = 'inline-flex';
            }
            showRoomToast("New message from " + sender);
        }
    }
}

// ==========================================================================
// 8. PEOPLE SIDEBAR LIST & RECRUITER HOST CONTROLS (MUTE / KICK)
// ==========================================================================
function updatePeopleSidebarList(participants) {
    const container = document.getElementById('peopleListContainer');
    if (!container) return;

    container.innerHTML = '';

    participants.forEach(p => {
        const isMe = (p.peer_id === myPeerId);
        const nameLabel = p.participant_name + (isMe ? ' (You)' : '');
        const isMicLive = isMe ? isMicOn : !!p.is_mic_on;

        const row = document.createElement('div');
        row.className = 'people-item';

        const left = document.createElement('div');
        left.style.cssText = 'display:flex; align-items:center; gap:10px;';
        const av = document.createElement('div');
        av.className = 'people-avatar';
        av.textContent = getInitialsFromName(p.participant_name);
        const info = document.createElement('div');
        const nameDiv = document.createElement('div');
        nameDiv.style.cssText = 'font-size:13px; font-weight:600; color:#fff;';
        nameDiv.textContent = nameLabel;
        const roleDiv = document.createElement('div');
        roleDiv.style.cssText = 'font-size:11px; color:rgba(255,255,255,0.5);';
        roleDiv.textContent = p.participant_role || '';
        info.append(nameDiv, roleDiv);
        left.append(av, info);
        const right = document.createElement('div');
        right.style.cssText = 'display:flex; align-items:center; gap:8px;';
        if (isRecruiter && !isMe) {
            const actWrap = document.createElement('div');
            actWrap.className = 'host-actions-wrap';
            const muteBtn = document.createElement('button');
            muteBtn.type = 'button';
            muteBtn.className = 'btn-host-ctrl btn-host-mute';
            muteBtn.title = "Mute Participant's Mic";
            muteBtn.setAttribute('aria-label', 'Mute Participant');
            muteBtn.innerHTML = '<i class="fas fa-microphone-slash"></i>';
            muteBtn.addEventListener('click', () => hostMutePeer(p.peer_id, p.participant_name));
            const kickBtn = document.createElement('button');
            kickBtn.type = 'button';
            kickBtn.className = 'btn-host-ctrl btn-host-kick';
            kickBtn.title = 'Remove from Meeting';
            kickBtn.setAttribute('aria-label', 'Remove from Meeting');
            kickBtn.innerHTML = '<i class="fas fa-user-minus"></i>';
            kickBtn.addEventListener('click', () => hostKickPeer(p.peer_id, p.participant_name));
            actWrap.append(muteBtn, kickBtn);
            right.appendChild(actWrap);
        }
        const micSpan = document.createElement('span');
        micSpan.style.cssText = 'font-size:12px; color:' + (isMicLive ? '#00d9a5' : '#ef4444') + ';';
        micSpan.innerHTML = '<i class="fas fa-' + (isMicLive ? 'microphone' : 'microphone-slash') + '"></i>';
        right.appendChild(micSpan);
        row.append(left, right);
        container.appendChild(row);
    });
}

function hostMutePeer(targetPeerId, targetName) {
    if (!isRecruiter) return;
    if (peers[targetPeerId] && peers[targetPeerId].dataConn && peers[targetPeerId].dataConn.open) {
        peers[targetPeerId].dataConn.send({
            type: 'host_mute_command',
            by: currentUserName
        });
        showRoomToast("Mute command sent to " + targetName);
    }
}

function hostKickPeer(targetPeerId, targetName) {
    if (!isRecruiter) return;
    if (!confirm("Are you sure you want to remove " + targetName + " from this meeting?")) return;

    if (peers[targetPeerId] && peers[targetPeerId].dataConn && peers[targetPeerId].dataConn.open) {
        peers[targetPeerId].dataConn.send({
            type: 'host_kick_command',
            by: currentUserName
        });
    }

    // Inform server to remove their active presence record
    fetch(CFG.urls.leave, {
        method: 'POST',
        headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
        body: new URLSearchParams({ _csrf_token: CSRF_TOKEN, csrf_token: CSRF_TOKEN, peer_id: targetPeerId })
    }).catch(() => {});

    removeParticipantTile(targetPeerId);
    if (peers[targetPeerId]) {
        if (peers[targetPeerId].call) peers[targetPeerId].call.close();
        if (peers[targetPeerId].dataConn) peers[targetPeerId].dataConn.close();
        delete peers[targetPeerId];
    }
    showRoomToast(targetName + " was removed from the meeting.");
}

// Auto-saving Recruiter Notes
let notesDebounceTimer = null;
const notesTextarea = document.getElementById('recruiterNotesText');
if (notesTextarea) {
    notesTextarea.addEventListener('input', () => {
        clearTimeout(notesDebounceTimer);
        notesDebounceTimer = setTimeout(() => {
            saveRecruiterNotes(false);
        }, 1500);
    });
}

async function saveRecruiterNotes(showNotification = false) {
    const textEl = document.getElementById('recruiterNotesText');
    if (!textEl) return;
    const notesContent = textEl.value;

    try {
        const res = await fetch(CFG.urls.notes, {
            method: 'POST',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
            body: new URLSearchParams({
                _csrf_token: CSRF_TOKEN,
                csrf_token: CSRF_TOKEN,
                notes: notesContent
            })
        });
        const data = await res.json();
        if (data.success) {
            const statusEl = document.getElementById('notesSaveStatus');
            if (statusEl) {
                statusEl.style.display = 'inline-block';
                setTimeout(() => { statusEl.style.display = 'none'; }, 3000);
            }
            if (showNotification) {
                showRoomToast("Evaluation notes saved to database!");
            }
        }
    } catch(err) {
        if (window.debugMode) { console.warn('Save notes error:', err); }
    }
}

// ==========================================================================
// 9. SIDEBAR TABS & TOGGLES
// ==========================================================================
let currentActiveSidebarTab = null;

function toggleSidebarTab(tabName) {
    const sidebar = document.getElementById('sidebarPanel');
    if (sidebar.style.display === 'flex' && currentActiveSidebarTab === tabName) {
        closeSidebar();
    } else {
        openSidebar(tabName);
    }
}

function openSidebar(tabName) {
    const sidebar = document.getElementById('sidebarPanel');
    sidebar.style.display = 'flex';
    switchSidebarTab(tabName);
}

function closeSidebar() {
    const sidebar = document.getElementById('sidebarPanel');
    sidebar.style.display = 'none';
    currentActiveSidebarTab = null;

    document.querySelectorAll('.dock-btn').forEach(btn => btn.classList.remove('is-active-tab'));
}

function switchSidebarTab(tabName) {
    currentActiveSidebarTab = tabName;

    // Reset unread chat counter when user opens the chat tab
    if (tabName === 'chat') {
        unreadChatCount = 0;
        const badge = document.getElementById('chatBadge');
        if (badge) badge.style.display = 'none';
    }

    // Update Tab buttons
    document.querySelectorAll('.sidebar-tab-btn').forEach(btn => btn.classList.remove('active'));
    const activeBtn = document.getElementById('tabBtn_' + tabName);
    if (activeBtn) activeBtn.classList.add('active');

    // Update Content Panes
    document.querySelectorAll('.sidebar-content-pane').forEach(pane => pane.classList.remove('active'));
    const activePane = document.getElementById('pane_' + tabName);
    if (activePane) activePane.classList.add('active');

    // Highlight corresponding dock button
    document.querySelectorAll('.dock-btn').forEach(btn => btn.classList.remove('is-active-tab'));
    if (tabName === 'chat') document.getElementById('btnChat').classList.add('is-active-tab');
    if (tabName === 'people') document.getElementById('btnPeople').classList.add('is-active-tab');
    if (tabName === 'profile') {
        const btnP = document.getElementById('btnProfile');
        if (btnP) btnP.classList.add('is-active-tab');
    }
    if (tabName === 'notes') {
        const btnN = document.getElementById('btnNotes');
        if (btnN) btnN.classList.add('is-active-tab');
    }
    if (tabName === 'info') document.getElementById('btnInfo').classList.add('is-active-tab');
}

// ==========================================================================
// 10. INVITE PANELIST MODAL, COPY LINK & REAL-TIME TOASTS
// ==========================================================================
function openInviteModal() {
    const modal = document.getElementById('invitePanelistModal');
    if (modal) {
        modal.style.display = 'flex';
        const alertEl = document.getElementById('panelistInviteAlert');
        if (alertEl) alertEl.style.display = 'none';
        const emailInput = document.getElementById('panelistEmail');
        if (emailInput) setTimeout(() => emailInput.focus(), 50);
    }
}

function closeInviteModal() {
    const modal = document.getElementById('invitePanelistModal');
    if (modal) modal.style.display = 'none';
}

function copyInviteLinkFromModal() {
    const input = document.getElementById('inviteRoomLinkInput');
    if (!input) return;
    input.select();
    input.setSelectionRange(0, 99999);
    try {
        navigator.clipboard.writeText(input.value);
    } catch(e) {
        document.execCommand('copy');
    }
    const btnText = document.getElementById('copyLinkBtnText');
    if (btnText) {
        const originalText = btnText.innerText;
        btnText.innerText = 'Copied!';
        setTimeout(() => { btnText.innerText = originalText; }, 2000);
    }
    showRoomToast('Room join link copied to clipboard!', 'success', 'fa-copy');
}

async function submitPanelistInvite(event) {
    event.preventDefault();
    const btn = document.getElementById('btnSendPanelistInvite');
    const alertEl = document.getElementById('panelistInviteAlert');
    const email = document.getElementById('panelistEmail').value.trim();
    const name = document.getElementById('panelistName').value.trim();
    const role = document.getElementById('panelistRole').value;

    if (!email) return;

    btn.disabled = true;
    btn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> <span>Sending...</span>';
    alertEl.style.display = 'none';

    try {
        const res = await fetch(CFG.urls.invitePanelist, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/x-www-form-urlencoded'
            },
            body: new URLSearchParams({
                _csrf_token: CSRF_TOKEN,
                csrf_token: CSRF_TOKEN,
                email: email,
                name: name,
                role: role
            })
        });

        const data = await res.json();
        if (data.success) {
            alertEl.className = 'panelist-alert alert-success';
            alertEl.textContent = '';
            const okIcon = document.createElement('i');
            okIcon.className = 'fas fa-check-circle';
            alertEl.append(okIcon, document.createTextNode(' ' + (data.message || 'Invitation sent.')));
            alertEl.style.display = 'block';
            document.getElementById('panelistInviteForm').reset();
            showRoomToast(`Invitation sent to ${name || email} as ${role}!`, 'success', 'fa-envelope-open-text');
            setTimeout(() => {
                closeInviteModal();
            }, 2500);
        } else {
            alertEl.className = 'panelist-alert alert-error';
            alertEl.textContent = '';
            const errIcon = document.createElement('i');
            errIcon.className = 'fas fa-exclamation-circle';
            alertEl.append(errIcon, document.createTextNode(' ' + (data.message || 'Failed to send invitation.')));
            alertEl.style.display = 'block';
        }
    } catch(err) {
        alertEl.className = 'panelist-alert alert-error';
        alertEl.innerHTML = `<i class="fas fa-exclamation-circle"></i> Network error sending invitation.`;
        alertEl.style.display = 'block';
    } finally {
        btn.disabled = false;
        btn.innerHTML = '<i class="fas fa-paper-plane"></i> <span>Send Invitation Email</span>';
    }
}

function copyInviteLink() {
    openInviteModal();
}

function fallbackCopy(text) {
    const tempInput = document.createElement('input');
    tempInput.value = text;
    document.body.appendChild(tempInput);
    tempInput.select();
    document.execCommand('copy');
    document.body.removeChild(tempInput);
    showRoomToast("Interview meeting link copied!", 'success', 'fa-copy');
}

let roomToastTimer = null;
function showRoomToast(msg, type = 'success', iconClass = null) {
    const toast = document.getElementById('roomToast');
    const toastText = document.getElementById('roomToastText');
    const toastIcon = toast ? toast.querySelector('i') : null;
    if (!toast || !toastText) return;

    if (roomToastTimer) clearTimeout(roomToastTimer);

    // Apply color theme
    toast.className = 'room-toast toast-' + type;
    toastText.innerText = msg;

    // Apply appropriate FontAwesome icon
    if (toastIcon) {
        let chosenIcon = iconClass;
        let iconColor = '#00d9a5';

        if (type === 'warning') {
            chosenIcon = chosenIcon || 'fa-exclamation-triangle';
            iconColor = '#f59e0b';
        } else if (type === 'info') {
            chosenIcon = chosenIcon || 'fa-info-circle';
            iconColor = '#6366f1';
        } else {
            chosenIcon = chosenIcon || 'fa-check-circle';
            iconColor = '#00d9a5';
        }

        toastIcon.className = 'fas ' + chosenIcon;
        toastIcon.style.color = iconColor;
    }

    toast.style.display = 'inline-flex';
    roomToastTimer = setTimeout(() => {
        toast.style.display = 'none';
    }, 4000);
}

// Close invite modal on backdrop click
window.addEventListener('click', (e) => {
    const inviteModal = document.getElementById('invitePanelistModal');
    if (inviteModal && e.target === inviteModal) {
        closeInviteModal();
    }
});

// ==========================================================================
// 11. CALL DURATION TIMER & LEAVE / END MEETING WORKFLOWS
// ==========================================================================
function startTimer() {
    function updateCallTimer() {
        const now = Date.now();
        callSeconds = Math.max(0, Math.floor((now - meetingStartTime) / 1000));
        const mins = Math.floor(callSeconds / 60);
        const secs = callSeconds % 60;
        const formatted = (mins < 10 ? '0' + mins : mins) + ':' + (secs < 10 ? '0' + secs : secs);
        const timerEl = document.getElementById('callTimer');
        if (timerEl) timerEl.innerText = formatted;
    }
    updateCallTimer();
    if (timerInterval) clearInterval(timerInterval);
    timerInterval = setInterval(updateCallTimer, 1000);
}

// Leave meeting trigger
document.getElementById('btnLeaveCall').addEventListener('click', function() {
    if (isRecruiter) {
        // Show Google Meet Host leave dialog (Leave vs End for Everyone)
        document.getElementById('hostLeaveModal').style.display = 'flex';
    } else {
        // Candidate leave: Can re-join anytime while meeting is active!
        if (confirm("Leave this interview meeting? You can re-join anytime using your meeting link while the interview is ongoing.")) {
            cleanupAndExit();
            window.location.href = CFG.urls.seekerApps;
        }
    }
});

// Host "Just Leave Call" (meeting stays open, host can return)
function hostJustLeave() {
    document.getElementById('hostLeaveModal').style.display = 'none';
    cleanupAndExit();
    window.location.href = CFG.urls.recruiterApplicants;
}

// Host selects "End Meeting for Everyone" -> opens feedback form
function openEndMeetingFeedback() {
    document.getElementById('hostLeaveModal').style.display = 'none';
    const notesText = document.getElementById('recruiterNotesText');
    if (notesText && document.getElementById('modalFeedbackText')) {
        document.getElementById('modalFeedbackText').value = notesText.value;
    }
    document.getElementById('feedbackModal').style.display = 'flex';
}

// Submit End Meeting for Everyone
async function submitEndMeeting(event) {
    event.preventDefault();
    const btn = document.getElementById('btnConfirmEndMeeting');
    btn.disabled = true;
    btn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Ending Meeting...';

    const feedback = document.getElementById('modalFeedbackText').value;
    const appStatus = document.getElementById('modalAppStatus').value;

    // 1. Broadcast "meeting_ended" to all connected mesh peers so their screens redirect immediately
    for (const pId in peers) {
        if (peers[pId].dataConn && peers[pId].dataConn.open) {
            peers[pId].dataConn.send({
                type: 'meeting_ended',
                by: currentUserName
            });
        }
    }

    // 2. Call server endpoint to set interview status to 'completed' and update application pipeline
    try {
        const res = await fetch(CFG.urls.endMeeting, {
            method: 'POST',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
            body: new URLSearchParams({
                _csrf_token: CSRF_TOKEN,
                csrf_token: CSRF_TOKEN,
                feedback: feedback,
                app_status_update: appStatus
            })
        });
        const data = await res.json();
        
        cleanupAndExit();
        window.location.href = CFG.urls.roomUrl;
    } catch(err) {
        if (window.debugMode) { console.error('End meeting error:', err); }
        cleanupAndExit();
        window.location.href = CFG.urls.roomUrl;
    }
}

function cleanupAndExit() {
    if (heartbeatTimer) clearInterval(heartbeatTimer);
    if (timerInterval) clearInterval(timerInterval);

    // Inform server of leave
    try {
        navigator.sendBeacon(CFG.urls.leave, new URLSearchParams({
            csrf_token: CSRF_TOKEN,
            peer_id: myPeerId
        }));
    } catch(e) {
        if (window.debugMode) { console.warn("sendBeacon leave notification failed:", e); }
    }

    // Stop prejoin stream if open
    if (prejoinStream) {
        prejoinStream.getTracks().forEach(t => t.stop());
        prejoinStream = null;
    }

    // Stop local tracks
    if (localStream) localStream.getTracks().forEach(t => t.stop());
    if (screenStream) screenStream.getTracks().forEach(t => t.stop());

    // Destroy peer connection
    if (peer) peer.destroy();
}

window.addEventListener('beforeunload', () => {
    cleanupAndExit();
});

// The Pre-Join Green Room Modal is shown on page load.
// User explicitly chooses Camera ON or OFF before entering.
window.addEventListener('DOMContentLoaded', () => {
    if (window.debugMode) { console.log((window.APP_SITE_NAME || 'Portal') + ' Interview Room ready. Waiting for user pre-join selection.'); }
});
if (window.NexHireActions) {
    window.NexHireActions.register({
        openInviteModal: openInviteModal,
        closeInviteModal: closeInviteModal,
        copyInviteLinkFromModal: copyInviteLinkFromModal,
        submitPanelistInvite: submitPanelistInvite,
        toggleSidebarTab: toggleSidebarTab,
        switchSidebarTab: switchSidebarTab,
        closeSidebar: closeSidebar,
        sendChatMessage: sendChatMessage,
        saveRecruiterNotes: saveRecruiterNotes,
        enterRoom: enterRoom,
        hostJustLeave: hostJustLeave,
        openEndMeetingFeedback: openEndMeetingFeedback,
        submitEndMeeting: submitEndMeeting
    });
}
    function _registerRoomDeferred() {
        if (window.NexHireActions && typeof window.NexHireActions.register === 'function') {
            window.NexHireActions.register({
                openInviteModal: openInviteModal,
                closeInviteModal: closeInviteModal,
                copyInviteLinkFromModal: copyInviteLinkFromModal,
                submitPanelistInvite: submitPanelistInvite,
                toggleSidebarTab: toggleSidebarTab,
                switchSidebarTab: switchSidebarTab,
                closeSidebar: closeSidebar,
                sendChatMessage: sendChatMessage,
                saveRecruiterNotes: saveRecruiterNotes,
                enterRoom: enterRoom,
                hostJustLeave: hostJustLeave,
                openEndMeetingFeedback: openEndMeetingFeedback,
                submitEndMeeting: submitEndMeeting
            });
        }
    }
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', _registerRoomDeferred);
    }
})();
