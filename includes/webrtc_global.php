<!-- GLOBAL WEBRTC MESH OVERLAY -->
<div id="global-call-overlay" style="display: none; position: fixed; top: 0; left: 0; width: 100vw; height: 100vh; background: rgba(0,0,0,0.95); z-index: 9999; backdrop-filter: blur(20px); flex-direction: column; align-items: center; justify-content: center; font-family: 'Inter', sans-serif;">
    
    <!-- Video Grid for Mesh Topology -->
    <div id="video-grid" style="display: none; width: 100%; height: 100%; padding: 30px; padding-bottom: 150px; display: grid; gap: 20px; align-items: center; justify-content: center; grid-template-columns: 1fr; grid-template-rows: 1fr;">
        <!-- Remote videos injected here -->
    </div>
    
    <!-- Local Preview / Picture-in-Picture -->
    <div id="local-video-wrapper" style="position: absolute; top: 30px; right: 30px; width: 320px; height: 180px; border-radius: 20px; overflow: hidden; border: 2px solid var(--accent); box-shadow: 0 15px 40px rgba(0,0,0,0.6); z-index: 20; transition: 0.3s;">
        <video id="localVideoGlobal" autoplay playsinline muted style="width: 100%; height: 100%; object-fit: cover; background: #111; transform: scaleX(-1);"></video>
        <div id="mic-indicator" style="position: absolute; bottom: 10px; left: 10px; background: rgba(0,0,0,0.5); padding: 5px; border-radius: 50%; width: 30px; height: 30px; display: flex; align-items: center; justify-content: center; color: #fff;">
            <i class="fa-solid fa-microphone"></i>
        </div>
    </div>

    <!-- Central Lobby UI (Visible before connection) -->
    <div id="lobby-ui" style="position: absolute; top: 50%; left: 50%; transform: translate(-50%, -50%); text-align: center; z-index: 30; width: 100%; max-width: 600px; padding: 40px;">
        <img id="call-avatar-global" src="" style="width: 120px; height: 120px; border-radius: 40px; border: 4px solid var(--accent); margin-bottom: 25px; box-shadow: 0 0 30px var(--accent-glow);">
        <h1 id="call-username-global" style="margin: 0; color: #fff; font-size: 2.5rem; font-weight: 900; text-shadow: 0 5px 15px rgba(0,0,0,0.5);">Room</h1>
        <p id="call-status-global" style="color: var(--accent); font-weight: 700; letter-spacing: 2px; margin-top: 10px; text-transform: uppercase;">НАСТРОЙКА ПЕРЕД ВЫЗОВОМ</p>
        
        <div id="lobby-actions" style="margin-top: 40px; display: flex; gap: 20px; justify-content: center;">
            <button id="btn-create-room" onclick="finalCreateRoom()" style="display: none; background: var(--accent); color: #fff; border: none; padding: 15px 40px; border-radius: 15px; font-size: 1.1rem; font-weight: 800; cursor: pointer; box-shadow: 0 10px 20px rgba(255,77,0,0.3); transition: 0.3s;">НАЧАТЬ</button>
            <button id="btn-accept-call" onclick="finalAcceptCall()" style="display: none; background: #00c851; color: #fff; border: none; padding: 15px 40px; border-radius: 15px; font-size: 1.1rem; font-weight: 800; cursor: pointer; box-shadow: 0 10px 20px rgba(0,200,81,0.3); transition: 0.3s;">ПРИНЯТЬ ВЫЗОВ</button>
            <button id="btn-decline-call" onclick="declineCallGlobal()" style="display: none; background: #ff4444; color: #fff; border: none; padding: 15px 40px; border-radius: 15px; font-size: 1.1rem; font-weight: 800; cursor: pointer; box-shadow: 0 10px 20px rgba(255,68,68,0.3); transition: 0.3s;">ОТКЛОНИТЬ</button>
        </div>
    </div>

    <!-- Group Room Info -->
    <div id="group-room-info" style="display: none; position: absolute; top: 30px; left: 30px; z-index: 20; background: rgba(0,0,0,0.6); padding: 15px 25px; border-radius: 15px; border: 1px solid rgba(255,255,255,0.1); backdrop-filter: blur(10px);">
        <div style="font-size: 1.2rem; font-weight: 800; color: #fff;" id="group-room-name">Групповой звонок</div>
        <div style="font-size: 0.8rem; color: var(--accent); margin-top: 5px;">Участников: <span id="group-room-count">1</span></div>
        <button onclick="promptInvite()" class="glass-button" style="margin-top: 15px; padding: 8px 15px; font-size: 0.75rem; width: 100%;"><i class="fa-solid fa-user-plus"></i> Пригласить (ID)</button>
    </div>

    <!-- Persistent Bottom Controls -->
    <div id="bottom-controls" style="position: absolute; bottom: 50px; display: flex; gap: 20px; background: rgba(20,20,20,0.85); padding: 20px 40px; border-radius: 60px; border: 1px solid rgba(255,255,255,0.1); backdrop-filter: blur(25px); z-index: 100;">
        <button onclick="toggleMuteGlobal()" id="btn-mute-global" class="global-ctrl-btn" title="Выкл звук"><i class="fa-solid fa-microphone"></i></button>
        <button onclick="toggleVideoGlobal()" id="btn-video-global" class="global-ctrl-btn" title="Выкл камеру"><i class="fa-solid fa-video"></i></button>
        <button onclick="switchModeGlobal()" id="btn-mode-global" class="global-ctrl-btn" title="Демонстрация экрана"><i class="fa-solid fa-desktop"></i></button>
        <button onclick="endCallGlobal()" class="global-ctrl-btn hangup" style="background: #ff4444;" title="Завершить"><i class="fa-solid fa-phone-slash"></i></button>
    </div>
</div>

<style>
    .global-ctrl-btn {
        width: 65px; height: 65px; border-radius: 50%; border: none; background: rgba(255,255,255,0.05);
        color: #fff; cursor: pointer; transition: 0.3s; display: flex; align-items: center; justify-content: center; font-size: 1.5rem;
    }
    .global-ctrl-btn:hover { background: rgba(255,255,255,0.15); transform: translateY(-5px); box-shadow: 0 5px 15px rgba(0,0,0,0.3); }
    .global-ctrl-btn.off { background: #ff4444 !important; color: #fff; box-shadow: 0 5px 15px rgba(255,68,68,0.3); }
    .global-ctrl-btn.active-mode { background: var(--accent) !important; color: #fff; }
</style>

<script>
    const gMyUserId = <?php echo $_SESSION['user_id'] ?? 0; ?>;
    const gConfig = { iceServers: [{ urls: 'stun:stun.l.google.com:19302' }] };
    
    let gLocalStream;
    let gMuted = false;
    let gVideoOff = false;
    let gMode = 'camera';
    
    // Group State
    let gRoomId = null;
    let gIsCalling = false;
    let gIncomingInvite = null;
    let peerConnections = {}; // { userId: RTCPeerConnection }
    let remoteStreams = {}; // { userId: MediaStream }
    let knownParticipants = []; // Array of user_ids
    let pingInterval = null;

    async function initMedia(isDemo) {
        try {
            if (isDemo) {
                gLocalStream = await navigator.mediaDevices.getDisplayMedia({ video: { width: 1920, height: 1080, frameRate: 60 }, audio: true });
                document.getElementById('localVideoGlobal').style.transform = 'scaleX(1)';
            } else {
                gLocalStream = await navigator.mediaDevices.getUserMedia({ video: true, audio: true });
                document.getElementById('localVideoGlobal').style.transform = 'scaleX(-1)';
            }
            document.getElementById('localVideoGlobal').srcObject = gLocalStream;
            
            if (gMuted) gLocalStream.getAudioTracks().forEach(t => t.enabled = false);
            if (gVideoOff) gLocalStream.getVideoTracks().forEach(t => t.enabled = false);
            return true;
        } catch (e) {
            console.error(e);
            alert('Не удалось получить доступ к камере/микрофону');
            return false;
        }
    }

    // UPDATE UI GRID
    function updateVideoGrid() {
        const grid = document.getElementById('video-grid');
        const numVideos = Object.keys(remoteStreams).length;
        if (numVideos === 0) return;
        
        if (numVideos === 1) {
            grid.style.gridTemplateColumns = '1fr';
            grid.style.gridTemplateRows = '1fr';
        } else if (numVideos === 2) {
            grid.style.gridTemplateColumns = '1fr 1fr';
            grid.style.gridTemplateRows = '1fr';
        } else if (numVideos <= 4) {
            grid.style.gridTemplateColumns = '1fr 1fr';
            grid.style.gridTemplateRows = '1fr 1fr';
        } else {
            grid.style.gridTemplateColumns = 'repeat(auto-fit, minmax(300px, 1fr))';
            grid.style.gridTemplateRows = 'repeat(auto-fit, minmax(200px, 1fr))';
        }
    }

    // PEER CONNECTION FACTORY
    function getPeerConnection(userId) {
        if (peerConnections[userId]) return peerConnections[userId];
        
        const pc = new RTCPeerConnection(gConfig);
        peerConnections[userId] = pc;
        
        if (gLocalStream) {
            gLocalStream.getTracks().forEach(t => pc.addTrack(t, gLocalStream));
        }
        
        pc.ontrack = e => {
            if (!remoteStreams[userId]) {
                remoteStreams[userId] = e.streams[0];
                const vWrapper = document.createElement('div');
                vWrapper.id = 'wrapper-' + userId;
                vWrapper.style.width = '100%';
                vWrapper.style.height = '100%';
                vWrapper.style.position = 'relative';
                vWrapper.style.borderRadius = '15px';
                vWrapper.style.overflow = 'hidden';
                vWrapper.style.border = '1px solid rgba(255,255,255,0.1)';
                vWrapper.style.background = '#000';
                vWrapper.style.boxShadow = '0 10px 30px rgba(0,0,0,0.5)';

                const v = document.createElement('video');
                v.id = 'remote-video-' + userId;
                v.srcObject = e.streams[0];
                v.autoplay = true;
                v.playsInline = true;
                v.style.width = '100%';
                v.style.height = '100%';
                v.style.objectFit = 'contain';
                
                const label = document.createElement('div');
                label.innerText = 'Игрок ID: ' + userId;
                label.style.position = 'absolute';
                label.style.bottom = '15px';
                label.style.left = '15px';
                label.style.background = 'rgba(0,0,0,0.6)';
                label.style.color = '#fff';
                label.style.padding = '5px 15px';
                label.style.borderRadius = '10px';
                label.style.fontSize = '0.8rem';
                label.style.fontWeight = '700';

                vWrapper.appendChild(v);
                vWrapper.appendChild(label);
                document.getElementById('video-grid').appendChild(vWrapper);
                updateVideoGrid();
            }
        };
        
        pc.onicecandidate = e => {
            if (e.candidate) sendGSignal('candidate', { room_id: gRoomId, candidate: e.candidate }, userId);
        };
        
        return pc;
    }

    function removeParticipant(userId) {
        if (peerConnections[userId]) {
            peerConnections[userId].close();
            delete peerConnections[userId];
        }
        delete remoteStreams[userId];
        const w = document.getElementById('wrapper-' + userId);
        if (w) w.remove();
        knownParticipants = knownParticipants.filter(p => p !== userId);
        updateVideoGrid();
    }

    // INITIATE CALL TO SPECIFIC USER (Creates room and invites)
    async function startCallGlobal(contactId, username, avatar, isDemo = false) {
        gMode = isDemo ? 'demo' : 'camera';
        
        document.getElementById('call-username-global').innerText = username;
        document.getElementById('call-avatar-global').src = avatar;
        document.getElementById('global-call-overlay').style.display = 'flex';
        document.getElementById('lobby-ui').style.display = 'block';
        document.getElementById('video-grid').style.display = 'none';
        document.getElementById('group-room-info').style.display = 'none';
        document.getElementById('btn-accept-call').style.display = 'none';
        document.getElementById('btn-decline-call').style.display = 'none';
        document.getElementById('btn-create-room').style.display = 'block';
        document.getElementById('btn-create-room').dataset.inviteId = contactId;
        document.getElementById('call-status-global').innerText = 'ПРЕДПРОСМОТР КАМЕРЫ';
        
        await initMedia(isDemo);
    }

    async function finalCreateRoom() {
        document.getElementById('btn-create-room').style.display = 'none';
        document.getElementById('call-status-global').innerText = 'СОЗДАНИЕ КОМНАТЫ...';
        
        const fd = new URLSearchParams();
        fd.append('action', 'create_room');
        fd.append('name', document.getElementById('call-username-global').innerText);
        const res = await fetch('signaling.php', { method: 'POST', body: fd });
        const r = await res.json();
        
        if (r.success) {
            gRoomId = r.room_id;
            gIsCalling = true;
            
            document.getElementById('lobby-ui').style.display = 'none';
            document.getElementById('video-grid').style.display = 'grid';
            document.getElementById('group-room-info').style.display = 'block';
            document.getElementById('group-room-name').innerText = 'Вызов: ' + document.getElementById('call-username-global').innerText;
            
            startPingLoop();

            // Invite the initial user
            const inviteId = document.getElementById('btn-create-room').dataset.inviteId;
            if (inviteId) {
                sendGSignal('invite', { room_id: gRoomId, name: 'Вызов от ' + document.getElementById('call-username-global').innerText }, inviteId);
            }
        }
    }

    // INCOMING INVITE LOBBY
    async function showIncomingLobby(s) {
        const data = JSON.parse(s.data);
        gIncomingInvite = { sender_id: s.sender_id, room_id: data.room_id };
        
        document.getElementById('call-username-global').innerText = data.name || 'Входящий групповой вызов';
        document.getElementById('call-avatar-global').src = 'https://placehold.co/120x120/1a1a1a/ff4d00?text=CALL';
        document.getElementById('global-call-overlay').style.display = 'flex';
        document.getElementById('lobby-ui').style.display = 'block';
        document.getElementById('video-grid').style.display = 'none';
        document.getElementById('group-room-info').style.display = 'none';
        document.getElementById('btn-create-room').style.display = 'none';
        document.getElementById('btn-accept-call').style.display = 'block';
        document.getElementById('btn-decline-call').style.display = 'block';
        document.getElementById('call-status-global').innerText = 'НАСТРОЙТЕ ВАШУ КАМЕРУ';
        
        await initMedia(false);
    }

    async function finalAcceptCall() {
        if (!gIncomingInvite) return;
        document.getElementById('btn-accept-call').style.display = 'none';
        document.getElementById('btn-decline-call').style.display = 'none';
        document.getElementById('call-status-global').innerText = 'ПОДКЛЮЧЕНИЕ К КОМНАТЕ...';

        gRoomId = gIncomingInvite.room_id;
        
        const fd = new URLSearchParams();
        fd.append('action', 'join_room');
        fd.append('room_id', gRoomId);
        await fetch('signaling.php', { method: 'POST', body: fd });
        
        gIsCalling = true;
        gIncomingInvite = null;
        
        document.getElementById('lobby-ui').style.display = 'none';
        document.getElementById('video-grid').style.display = 'grid';
        document.getElementById('group-room-info').style.display = 'block';
        document.getElementById('group-room-name').innerText = document.getElementById('call-username-global').innerText;
        
        startPingLoop();
    }

    function declineCallGlobal() {
        endCallGlobal();
    }

    function endCallGlobal() {
        if (gRoomId) {
            const fd = new URLSearchParams();
            fd.append('action', 'leave_room'); fd.append('room_id', gRoomId);
            fetch('signaling.php', { method: 'POST', body: fd });
        }
        
        for (let userId in peerConnections) removeParticipant(userId);
        if (gLocalStream) { gLocalStream.getTracks().forEach(t => t.stop()); gLocalStream = null; }
        if (pingInterval) { clearInterval(pingInterval); pingInterval = null; }
        
        gIsCalling = false;
        gRoomId = null;
        gIncomingInvite = null;
        knownParticipants = [];
        
        document.getElementById('global-call-overlay').style.display = 'none';
        document.getElementById('localVideoGlobal').srcObject = null;
        document.getElementById('video-grid').innerHTML = '';
    }

    // MESH DISCOVERY LOOP
    function startPingLoop() {
        if (pingInterval) clearInterval(pingInterval);
        pingInterval = setInterval(async () => {
            if (!gRoomId || !gIsCalling) return;
            const fd = new URLSearchParams();
            fd.append('action', 'ping_room'); fd.append('room_id', gRoomId);
            const res = await fetch('signaling.php', { method: 'POST', body: fd });
            const r = await res.json();
            
            if (r.success) {
                const parts = r.participants.map(p => parseInt(p));
                document.getElementById('group-room-count').innerText = parts.length + 1; // + me
                
                // Add new
                for (let p of parts) {
                    if (!knownParticipants.includes(p)) {
                        knownParticipants.push(p);
                        // Tie breaker: higher ID creates offer to lower ID to prevent racing
                        if (gMyUserId > p) {
                            const pc = getPeerConnection(p);
                            const offer = await pc.createOffer();
                            await pc.setLocalDescription(offer);
                            sendGSignal('offer', { room_id: gRoomId, offer: offer }, p);
                        }
                    }
                }
                
                // Remove dropped
                const dropped = knownParticipants.filter(p => !parts.includes(p));
                for (let p of dropped) removeParticipant(p);
                
            } else if (r.error === 'Room closed') {
                alert('Комната была закрыта');
                endCallGlobal();
            }
        }, 3000);
    }

    // SIGNALING HANDLER
    async function sendGSignal(type, data, receiverId) {
        if (!receiverId) return;
        const fd = new URLSearchParams();
        fd.append('action', 'send'); fd.append('receiver_id', receiverId); fd.append('type', type); fd.append('data', JSON.stringify(data));
        fetch('signaling.php', { method: 'POST', body: fd });
    }

    setInterval(async () => {
        // Poll for global signals (invites, offers, answers)
        const res = await fetch('signaling.php?action=poll&peer_id=0');
        const r = await res.json();
        if (r.success && r.signals) {
            for (let s of r.signals) {
                try {
                    const data = JSON.parse(s.data);
                    
                    if (s.type === 'invite') {
                        if (!gIsCalling) showIncomingLobby(s);
                    } else if (s.type === 'offer' && gIsCalling && data.room_id === gRoomId) {
                        const pc = getPeerConnection(s.sender_id);
                        await pc.setRemoteDescription(new RTCSessionDescription(data.offer));
                        const answer = await pc.createAnswer();
                        await pc.setLocalDescription(answer);
                        sendGSignal('answer', { room_id: gRoomId, answer: answer }, s.sender_id);
                    } else if (s.type === 'answer' && gIsCalling && data.room_id === gRoomId) {
                        if (peerConnections[s.sender_id]) {
                            await peerConnections[s.sender_id].setRemoteDescription(new RTCSessionDescription(data.answer));
                        }
                    } else if (s.type === 'candidate' && gIsCalling && data.room_id === gRoomId) {
                        if (peerConnections[s.sender_id]) {
                            await peerConnections[s.sender_id].addIceCandidate(new RTCIceCandidate(data.candidate));
                        }
                    }
                } catch(e) { console.error('Signal parsing error', e); }
            }
        }
    }, 2000); // Fast signaling loop

    function promptInvite() {
        const id = prompt('Введите ID пользователя для приглашения в звонок:');
        if (id && !isNaN(parseInt(id))) {
            sendGSignal('invite', { room_id: gRoomId, name: 'Групповой звонок от ID ' + gMyUserId }, parseInt(id));
            alert('Приглашение отправлено');
        }
    }

    // LOCAL CONTROLS
    function toggleMuteGlobal() {
        gMuted = !gMuted;
        if (gLocalStream) gLocalStream.getAudioTracks().forEach(t => t.enabled = !gMuted);
        document.getElementById('btn-mute-global').classList.toggle('off', gMuted);
        document.getElementById('btn-mute-global').innerHTML = gMuted ? '<i class="fa-solid fa-microphone-slash"></i>' : '<i class="fa-solid fa-microphone"></i>';
        document.getElementById('mic-indicator').style.color = gMuted ? '#ff4444' : '#fff';
        document.getElementById('mic-indicator').innerHTML = gMuted ? '<i class="fa-solid fa-microphone-slash"></i>' : '<i class="fa-solid fa-microphone"></i>';
    }

    function toggleVideoGlobal() {
        gVideoOff = !gVideoOff;
        if (gLocalStream) gLocalStream.getVideoTracks().forEach(t => t.enabled = !gVideoOff);
        document.getElementById('btn-video-global').classList.toggle('off', gVideoOff);
        document.getElementById('btn-video-global').innerHTML = gVideoOff ? '<i class="fa-solid fa-video-slash"></i>' : '<i class="fa-solid fa-video"></i>';
    }

    async function switchModeGlobal() {
        if (!gLocalStream) return;
        const newMode = gMode === 'camera' ? 'demo' : 'camera';
        try {
            const newStream = (newMode === 'demo') 
                ? await navigator.mediaDevices.getDisplayMedia({ video: { width: 1920, height: 1080, frameRate: 60 }, audio: true })
                : await navigator.mediaDevices.getUserMedia({ video: true, audio: true });
            
            const vTrack = newStream.getVideoTracks()[0];
            
            // Replace track for ALL active peer connections
            for (let userId in peerConnections) {
                const sender = peerConnections[userId].getSenders().find(s => s.track && s.track.kind === 'video');
                if (sender) sender.replaceTrack(vTrack);
            }

            gLocalStream.getVideoTracks()[0].stop();
            gLocalStream = newStream;
            
            document.getElementById('localVideoGlobal').srcObject = gLocalStream;
            document.getElementById('localVideoGlobal').style.transform = newMode === 'demo' ? 'scaleX(1)' : 'scaleX(-1)';
            
            if (gMuted) gLocalStream.getAudioTracks().forEach(t => t.enabled = false);

            gMode = newMode;
            document.getElementById('btn-mode-global').classList.toggle('active-mode', gMode === 'demo');
            vTrack.onended = () => { if(gMode === 'demo') switchModeGlobal(); };
        } catch(e) { console.error('Mode switch failed', e); }
    }
</script>