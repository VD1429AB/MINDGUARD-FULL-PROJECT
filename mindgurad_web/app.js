const API_BASE = "http://localhost/mindguard-backend";
const app = document.getElementById("app");
const toastRoot = document.getElementById("toast-root");
const ADMIN_DEPARTMENTS = ["Engineering", "Marketing", "Sales", "HR", "Finance", "IT", "Operations"];
const MEDITATION_TRACKS = [
  { id: "audio1", title: "Deep Relaxation", artist: "Dr. Anya Sharma", subtitle: "Breathe deeply and let go of tension...", duration: "10:30", file: "audio1.mp3" },
  { id: "audio2", title: "Peaceful Sleep", artist: "Dr. Sarah Chen", subtitle: "Drift into restful slumber...", duration: "15:45", file: "audio2.mp3" },
  { id: "audio3", title: "Mindful Focus", artist: "Dr. Michael Torres", subtitle: "Enhance your concentration...", duration: "8:20", file: "audio3.mp3" }
];

const state = {
  route: "dashboard",
  token: localStorage.getItem("mindguard_token"),
  user: JSON.parse(localStorage.getItem("mindguard_user") || "null"),
  assessment: null,
  currentMeditationId: "audio1",
  meditationAutoplay: true,
  autoplaySelectedTrack: false
};
let pendingAuthNotice = "";
let emergencyTimer = null;
let emergencyCountdown = 20;
let emergencyCallPending = false;
let emergencyMediaRecorder = null;
let emergencyMediaStream = null;
let emergencyAudioChunks = [];
let cancelEmergencyRecording = false;
let emergencyAutoCallCanceled = false;
let emergencyFlowAbandoned = false;
let emergencyRecordingFailure = "";
let activeMeditationAudio = null;

function escapeHtml(value) {
  return String(value ?? "").replace(/[&<>"']/g, char => ({
    "&": "&amp;", "<": "&lt;", ">": "&gt;", '"': "&quot;", "'": "&#039;"
  })[char]);
}

function toast(message, type = "") {
  const item = document.createElement("div");
  item.className = `toast ${type}`;
  item.textContent = message;
  toastRoot.appendChild(item);
  setTimeout(() => item.remove(), 4200);
}

function clearEmergencyCountdown() {
  if (emergencyTimer) {
    clearInterval(emergencyTimer);
    emergencyTimer = null;
  }
}

async function api(path, options = {}) {
  const headers = { "Accept": "application/json", ...(options.headers || {}) };
  if (options.body && !(options.body instanceof FormData)) headers["Content-Type"] = "application/json";
  if (state.token) headers["Authorization"] = `Bearer ${state.token}`;

  let response;
  try {
    response = await fetch(`${API_BASE}/${path}`, { ...options, headers });
  } catch {
    throw new Error("Cannot reach the MindGuard backend. Start Apache and MySQL, then try again.");
  }

  let payload;
  try {
    payload = await response.json();
  } catch {
    throw new Error(`Backend returned an invalid response (${response.status}).`);
  }
  if (response.status === 401 && state.token && !path.startsWith("login")) {
    pendingAuthNotice = "Your session expired. Sign in again to continue.";
    clearSession();
    navigateTo("login");
  }
  if (!response.ok || payload.success === false) {
    throw new Error(payload.message || "The request could not be completed.");
  }
  return payload;
}

function saveSession(token, user) {
  state.token = token;
  state.user = user;
  localStorage.setItem("mindguard_token", token);
  localStorage.setItem("mindguard_user", JSON.stringify(user));
}

function clearSession() {
  clearEmergencyCountdown();
  stopEmergencyRecordingForLogout();
  state.token = null;
  state.user = null;
  state.assessment = null;
  localStorage.removeItem("mindguard_token");
  localStorage.removeItem("mindguard_user");
  location.hash = "#login";
}

function navigateTo(routeName) {
  const hash = `#${routeName}`;
  if (location.hash !== hash) {
    history.replaceState(null, "", hash);
  }
  route();
}

function initials(name) {
  return String(name || "MindGuard").split(/\s+/).slice(0, 2).map(v => v[0]).join("").toUpperCase();
}

function formatDate(value) {
  if (!value) return "Recent";
  const date = new Date(String(value).replace(" ", "T"));
  return Number.isNaN(date.getTime()) ? value : date.toLocaleDateString(undefined, { day: "numeric", month: "short", year: "numeric" });
}

function authPage(mode = "login") {
  const register = mode === "register";
  app.innerHTML = `
    <main class="auth-shell">
      <section class="auth-brand">
        <div class="brand-mark"><span class="brand-icon">M</span> MindGuard</div>
        <div>
          <h1>${register ? "Start feeling supported." : "Your wellbeing matters."}</h1>
          <p>Private stress assessments, practical guidance, and a clear view of your wellbeing history.</p>
        </div>
      </section>
      <section class="auth-panel">
        <form class="auth-card" id="auth-form">
          <h2>${register ? "Register" : "Welcome back"}</h2>
          <p class="subtitle">${register ? "Create your account to get started." : "Sign in to continue."}</p>
          ${!register ? `
            <div class="role-tabs">
              <button type="button" class="active" data-role="user">User</button>
              <button type="button" data-role="admin">Admin</button>
            </div>` : ""}
          <div class="form-grid">
            ${register ? `<div class="field"><label>Full Name</label><input name="full_name" autocomplete="name" required /></div>` : ""}
            <div class="field"><label>Email</label><input name="email" type="email" autocomplete="email" required /></div>
            <div class="field"><label>Password</label><input name="password" type="password" autocomplete="${register ? "new-password" : "current-password"}" required /></div>
            ${register ? `
              <div class="field"><label>Confirm Password</label><input name="confirm_password" type="password" autocomplete="new-password" required /></div>
              <div class="field"><label>Age</label><input name="age" type="number" inputmode="numeric" /></div>
              <div class="field"><label>Gender</label><select name="gender"><option value="">Select Gender</option><option>Male</option><option>Female</option></select></div>
              <div class="field"><label>Company Name</label><input name="company_name" /></div>
              <div class="field"><label>Employee ID</label><input name="employee_id" /></div>
              <div class="field"><label>Department</label><input name="department" /></div>
              <div class="field"><label>Company ID</label><input name="company_id" /></div>
              <div class="field"><label>Emergency Contact Name</label><input name="emergency_contact_name" /></div>
              <div class="field"><label>Emergency Contact Number</label><input name="emergency_contact_number" type="tel" /></div>
            ` : `
              <div id="admin-fields" class="form-grid hidden">
                <div class="field"><label>Company ID</label><input name="company_id" /></div>
                <div class="field"><label>Secret code</label><input name="secret_code" type="password" /></div>
              </div>`}
            <button class="primary-btn" type="submit">${register ? "Register" : "Sign in"}</button>
          </div>
          <p class="auth-switch">${register ? "Already have an account?" : "New to MindGuard?"}
            <button type="button" class="text-btn" id="switch-auth">${register ? "Login" : "Create account"}</button>
          </p>
        </form>
      </section>
    </main>`;

  if (pendingAuthNotice) {
    toast(pendingAuthNotice, "error");
    pendingAuthNotice = "";
  }

  document.getElementById("switch-auth").onclick = () => location.hash = register ? "#login" : "#register";

  let role = "user";
  document.querySelectorAll("[data-role]").forEach(button => {
    button.onclick = () => {
      role = button.dataset.role;
      document.querySelectorAll("[data-role]").forEach(v => v.classList.toggle("active", v === button));
      document.getElementById("admin-fields").classList.toggle("hidden", role !== "admin");
    };
  });

  document.getElementById("auth-form").onsubmit = async event => {
    event.preventDefault();
    const form = new FormData(event.currentTarget);
    const submit = event.currentTarget.querySelector('[type="submit"]');
    submit.disabled = true;
    try {
      if (register) {
        const payload = Object.fromEntries(form);
        if (payload.password !== payload.confirm_password) {
          throw new Error("Passwords do not match.");
        }
        payload.age = payload.age ? Number(payload.age) : 18;
        await api("register", { method: "POST", body: JSON.stringify(payload) });
        toast("Account created. Please sign in.", "success");
        location.hash = "#login";
      } else {
        const payload = { email: form.get("email"), password: form.get("password") };
        if (role === "admin") {
          payload.company_id = form.get("company_id");
          payload.secret_code = form.get("secret_code");
        }
        const result = await api("login", { method: "POST", body: JSON.stringify(payload) });
        const actualRole = String(result.data?.user?.role || "").toLowerCase();
        if (role !== actualRole) throw new Error(`Please use the ${actualRole || "correct"} login tab.`);
        saveSession(result.data.token, { ...result.data.user, role: actualRole });
        toast("Signed in successfully.", "success");
        navigateTo(role === "admin" ? "admin" : "dashboard");
      }
    } catch (error) {
      toast(error.message, "error");
    } finally {
      submit.disabled = false;
    }
  };
}

function shell(title, content) {
  const name = state.user?.name || "User";
  const isAdmin = state.user?.role === "admin";
  app.innerHTML = `
    <main class="app-shell">
      <aside class="sidebar">
        <div class="brand-mark"><span class="brand-icon">M</span> MindGuard</div>
        <nav class="nav">
          ${isAdmin
            ? `<button class="nav-btn ${state.route === "admin" ? "active" : ""}" data-route="admin">Overview</button>
               <button class="nav-btn ${state.route === "admin-users" ? "active" : ""}" data-route="admin-users">Users</button>
               <button class="nav-btn ${state.route === "admin-alerts" ? "active" : ""}" data-route="admin-alerts">Alerts</button>
               <button class="nav-btn ${state.route === "admin-analytics" ? "active" : ""}" data-route="admin-analytics">Analytics</button>`
            : `<button class="nav-btn ${state.route === "dashboard" ? "active" : ""}" data-route="dashboard">Home</button>
               <button class="nav-btn ${state.route === "assessment" ? "active" : ""}" data-route="assessment">Assessment</button>
               <button class="nav-btn ${state.route === "meditation" ? "active" : ""}" data-route="meditation">Meditation</button>
               <button class="nav-btn ${state.route === "history" ? "active" : ""}" data-route="history">History</button>
               <button class="nav-btn ${state.route === "profile" ? "active" : ""}" data-route="profile">Profile</button>`}
        </nav>
        <div class="sidebar-footer">
          <div class="user-mini"><span class="avatar">${escapeHtml(initials(name))}</span><span>${escapeHtml(name)}</span></div>
          <button class="logout-btn" id="logout">Sign out</button>
        </div>
      </aside>
      <section class="main">
        <header class="topbar"><h2>${escapeHtml(title)}</h2></header>
        <div class="content">${content}</div>
      </section>
    </main>`;
  document.querySelectorAll("[data-route]").forEach(button => {
    button.onclick = () => location.hash = `#${button.dataset.route}`;
  });
  document.getElementById("logout").onclick = clearSession;
}

async function dashboardPage() {
  state.route = "dashboard";
  shell("Dashboard", `<div class="loading">Loading your wellbeing summary...</div>`);
  try {
    const [profileResult, dashboardResult] = await Promise.all([
      api("profile"),
      api("dashboard")
    ]);
    const profile = profileResult.data;
    const dashboard = dashboardResult.data;
    state.user = { ...(state.user || {}), name: profile.full_name };
    localStorage.setItem("mindguard_user", JSON.stringify(state.user));
    const last = dashboard.last_assessment;
    const activities = dashboard.recent_activities || [];
    shell("Dashboard", `
      <div class="page-heading">
        <div><h1>Hi, ${escapeHtml(profile.full_name?.split(" ")[0] || "there")}</h1><p>How are you feeling today?</p></div>
        <div class="page-actions">
          <button class="secondary-btn" id="open-meditation">Meditation</button>
          <button class="primary-btn" style="width:auto" id="start-assessment">Start assessment</button>
        </div>
      </div>
      <div class="grid two">
        <article class="card status-card">
          <div>
            <div class="status">Current status</div>
            ${last ? `<div class="score">${escapeHtml(last.total_score)} / 100</div>` : `<div class="score">No data</div>`}
          </div>
          <div>${last ? `${escapeHtml(last.final_level)} stress · ${formatDate(last.calculated_at)}` : "Complete your first assessment to see your status."}</div>
        </article>
        <div class="grid two">
          <article class="card metric">Assessments<strong>${dashboard.has_assessments ? activities.length : "0"}</strong></article>
          <article class="card metric">Latest level<strong>${last ? escapeHtml(last.final_level) : "—"}</strong></article>
        </div>
      </div>
      <section class="card" style="margin-top:18px">
        <h3>Recent activity</h3>
        ${activities.length ? activities.map(item => `
          <div class="activity-row">
            <div><strong>Stress assessment</strong><div class="metric">${formatDate(item.calculated_at)}</div></div>
            <div><span class="pill ${escapeHtml(item.final_level)}">${escapeHtml(item.final_level)}</span> &nbsp; ${escapeHtml(item.total_score)} pts</div>
          </div>`).join("") : `<div class="loading" style="min-height:120px">No assessments yet.</div>`}
      </section>`);
    document.getElementById("start-assessment").onclick = () => location.hash = "#assessment";
    document.getElementById("open-meditation").onclick = () => location.hash = "#meditation";
  } catch (error) {
    shell("Dashboard", `<div class="card"><h3>Unable to load dashboard</h3><p>${escapeHtml(error.message)}</p><button class="secondary-btn" id="retry">Try again</button></div>`);
    document.getElementById("retry").onclick = dashboardPage;
  }
}

async function assessmentPage() {
  state.route = "assessment";
  shell("Stress Assessment", `<div class="loading">Preparing assessment...</div>`);
  try {
    if (!state.assessment?.sessionId) {
      const start = await api("chat?action=start", { method: "POST" });
      state.assessment = { sessionId: start.data.session_id, question: null, result: null };
    }
    await loadQuestion();
  } catch (error) {
    shell("Stress Assessment", `<div class="card"><h3>Assessment unavailable</h3><p>${escapeHtml(error.message)}</p><button class="secondary-btn" id="retry">Try again</button></div>`);
    document.getElementById("retry").onclick = assessmentPage;
  }
}

async function loadQuestion() {
  const result = await api(`chat?action=next-question&session_id=${state.assessment.sessionId}`);
  const data = result.data;
  if (data.is_complete) return completeAssessment();
  state.assessment.question = data;
  renderQuestion();
}

function renderQuestion() {
  const data = state.assessment.question;
  const progress = ((data.question_number - 1) / data.total_questions) * 100;
  shell("Stress Assessment", `
    <div class="assessment-shell">
      <div class="progress-track"><span style="width:${progress}%"></span></div>
      <article class="card question-card">
        <div class="metric">Question ${escapeHtml(data.question_number)} of ${escapeHtml(data.total_questions)}</div>
        <h1>${escapeHtml(data.question_text)}</h1>
        <div class="question-options">
          ${Object.entries(data.options).map(([key, text]) => `
            <button class="option" data-answer="${escapeHtml(key)}">
              <span class="option-key">${escapeHtml(key)}</span>
              <span>${escapeHtml(text)}</span>
            </button>`).join("")}
        </div>
      </article>
    </div>`);
  document.querySelectorAll("[data-answer]").forEach(button => {
    button.onclick = () => submitAnswer(button.dataset.answer);
  });
}

async function submitAnswer(answer) {
  document.querySelectorAll("[data-answer]").forEach(button => button.disabled = true);
  try {
    const answerResult = await api("chat?action=answer", {
      method: "POST",
      body: JSON.stringify({
        session_id: state.assessment.sessionId,
        question_id: state.assessment.question.question_id,
        answer
      })
    });
    if (answerResult.data.is_complete) {
      await completeAssessment();
    } else {
      await loadQuestion();
    }
  } catch (error) {
    toast(error.message, "error");
  }
}

async function completeAssessment() {
  try {
    const result = await api("chat?action=complete", {
      method: "POST",
      body: JSON.stringify({ session_id: state.assessment.sessionId })
    });
    const data = result.data;
    const scoreStyle = Math.max(0, Math.min(100, data.percentage));
    const emergencyContact = String(data.emergency_call?.emergency_contact || "").trim();
    const emergencyPhone = emergencyContact.replace(/[^0-9+]/g, "");
    shell("Assessment Result", `
      <div class="assessment-shell">
        <article class="card result-card">
          <h1>Your stress result</h1>
          <div class="score-ring" style="--score:${scoreStyle}%">
            <div class="score-ring-inner"><div><strong>${escapeHtml(data.total_score)}</strong><div class="metric">out of 100</div></div></div>
          </div>
          <span class="pill ${escapeHtml(data.stress_level)}">${escapeHtml(data.stress_level)} stress</span>
          ${data.is_emergency ? `
            <section class="emergency-card" role="alert">
              <h2>High stress detected</h2>
              ${emergencyContact ? `
                <p id="emergency-countdown-message">An automated call will be placed to your emergency contact in <strong><span id="emergency-countdown">20</span> seconds</strong>, unless you cancel.</p>
                <p class="emergency-contact">Emergency contact: <strong>${escapeHtml(emergencyContact)}</strong></p>
                <p id="emergency-status" class="emergency-status" aria-live="polite">Preparing emergency call...</p>
                <div class="emergency-actions">
                  <button class="primary-btn" id="emergency-call-now">Call now</button>
                  <button class="secondary-btn" id="emergency-cancel">Cancel automatic call</button>
                </div>
                <div class="emergency-recording-actions">
                  <button class="secondary-btn" id="emergency-record-start">Record a voice message</button>
                  <button class="primary-btn hidden" id="emergency-record-stop">Stop &amp; send recording</button>
                  <button class="secondary-btn hidden" id="emergency-record-cancel">Cancel recording</button>
                </div>
                <a class="emergency-manual-call hidden" id="emergency-manual-call" href="tel:${escapeHtml(emergencyPhone)}">Call ${escapeHtml(emergencyContact)} manually</a>
              ` : `
                <p>No emergency contact is configured, so MindGuard cannot place the call.</p>
                <button class="secondary-btn" id="emergency-edit-profile">Add an emergency contact in Profile</button>
              `}
            </section>` : ""}
          <ul class="recommendations">${(data.recommendations || []).map(item => `<li>${escapeHtml(item)}</li>`).join("")}</ul>
          <div class="grid two" style="margin-top:18px">
            <button class="secondary-btn" id="view-history">View history</button>
            <button class="primary-btn" id="done">Done</button>
          </div>
        </article>
      </div>`);
    document.getElementById("view-history").onclick = () => location.hash = "#history";
    document.getElementById("done").onclick = () => {
      clearEmergencyCountdown();
      state.assessment = null;
      location.hash = "#dashboard";
    };
    if (data.is_emergency && emergencyContact) {
      startEmergencyCountdown(data.session_id || state.assessment.sessionId, emergencyContact);
    } else if (data.is_emergency) {
      document.getElementById("emergency-edit-profile").onclick = () => location.hash = "#profile";
    }
  } catch (error) {
    toast(error.message, "error");
  }
}

function formatAudioTime(seconds) {
  const safeSeconds = Number.isFinite(seconds) ? Math.max(0, Math.floor(seconds)) : 0;
  return `${Math.floor(safeSeconds / 60)}:${String(safeSeconds % 60).padStart(2, "0")}`;
}

function meditationLibraryPage() {
  state.route = "meditation";
  shell("Meditation Library", `
    <div class="page-heading">
      <div><h1>Meditation Library</h1><p>Choose a guided session to relax, sleep, or focus.</p></div>
    </div>
    <div class="meditation-list">
      ${MEDITATION_TRACKS.map((track, index) => `
        <article class="card meditation-track">
          <div class="meditation-art meditation-art-${index + 1}" aria-hidden="true"><span>${index === 0 ? "◌" : index === 1 ? "☾" : "✦"}</span></div>
          <div class="meditation-track-info">
            <h3>${escapeHtml(track.title)}</h3>
            <p>${escapeHtml(track.artist)}</p>
            <span>${escapeHtml(track.subtitle)}</span>
          </div>
          <div class="meditation-track-action">
            <span class="metric">${escapeHtml(track.duration)}</span>
            <button class="primary-btn" data-play-track="${escapeHtml(track.id)}">Play</button>
          </div>
        </article>`).join("")}
    </div>`);

  document.querySelectorAll("[data-play-track]").forEach(button => {
    button.onclick = () => {
      state.currentMeditationId = button.dataset.playTrack;
      state.autoplaySelectedTrack = true;
      navigateTo("meditation-player");
    };
  });
}

function meditationPlayerPage() {
  state.route = "meditation";
  stopActiveMeditationAudio();
  const currentIndex = Math.max(0, MEDITATION_TRACKS.findIndex(track => track.id === state.currentMeditationId));
  const track = MEDITATION_TRACKS[currentIndex];
  shell("Meditation Audio", `
    <div class="meditation-player-shell">
      <button class="text-btn meditation-back" id="back-to-meditation">← Meditation Library</button>
      <article class="card meditation-player-card">
        <div class="meditation-player-art meditation-art-${currentIndex + 1}" aria-hidden="true"><span>${currentIndex === 0 ? "◌" : currentIndex === 1 ? "☾" : "✦"}</span></div>
        <h1>${escapeHtml(track.title)}</h1>
        <p class="meditation-artist">${escapeHtml(track.artist)}</p>
        <p class="meditation-subtitle">${escapeHtml(track.subtitle)}</p>
        <audio id="meditation-audio" preload="metadata" src="./assets/meditation/${escapeHtml(track.file)}"></audio>
        <div class="meditation-progress">
          <input id="meditation-seek" type="range" min="0" max="0" value="0" aria-label="Seek meditation audio" />
          <div class="meditation-time"><span id="meditation-current-time">0:00</span><span id="meditation-duration">${escapeHtml(track.duration)}</span></div>
        </div>
        <div class="meditation-controls">
          <button class="icon-control" id="meditation-previous" aria-label="Previous track">|◀</button>
          <button class="icon-control" id="meditation-rewind" aria-label="Rewind 15 seconds">−15</button>
          <button class="meditation-play" id="meditation-play" aria-label="Play">▶</button>
          <button class="icon-control" id="meditation-forward" aria-label="Forward 15 seconds">+15</button>
          <button class="icon-control" id="meditation-next" aria-label="Next track">▶|</button>
        </div>
        <label class="meditation-autoplay"><input id="meditation-autoplay" type="checkbox" ${state.meditationAutoplay ? "checked" : ""} /> Autoplay next meditation</label>
      </article>
    </div>`);

  const audio = document.getElementById("meditation-audio");
  activeMeditationAudio = audio;
  const seek = document.getElementById("meditation-seek");
  const playButton = document.getElementById("meditation-play");
  const updatePlaybackControls = () => {
    if (!seek.isConnected) return;
    const duration = Number.isFinite(audio.duration) ? audio.duration : 0;
    seek.max = String(Math.floor(duration));
    seek.value = String(Math.floor(audio.currentTime || 0));
    document.getElementById("meditation-current-time").textContent = formatAudioTime(audio.currentTime || 0);
    if (duration > 0) document.getElementById("meditation-duration").textContent = formatAudioTime(duration);
  };
  const playAudio = () => audio.play().catch(() => toast("Could not play this meditation audio.", "error"));
  const changeTrack = direction => {
    const nextIndex = (currentIndex + direction + MEDITATION_TRACKS.length) % MEDITATION_TRACKS.length;
    state.currentMeditationId = MEDITATION_TRACKS[nextIndex].id;
    state.autoplaySelectedTrack = true;
    navigateTo("meditation-player");
  };

  audio.addEventListener("loadedmetadata", updatePlaybackControls);
  audio.addEventListener("timeupdate", updatePlaybackControls);
  audio.addEventListener("play", () => { playButton.textContent = "Ⅱ"; playButton.setAttribute("aria-label", "Pause"); });
  audio.addEventListener("pause", () => { playButton.textContent = "▶"; playButton.setAttribute("aria-label", "Play"); });
  audio.addEventListener("error", () => {
    if (audio.isConnected) toast("Could not load meditation audio. Try again later.", "error");
  });
  audio.addEventListener("ended", () => {
    if (state.meditationAutoplay) {
      changeTrack(1);
    } else {
      audio.currentTime = 0;
      updatePlaybackControls();
    }
  });
  seek.oninput = () => {
    if (Number.isFinite(audio.duration)) audio.currentTime = Number(seek.value);
  };
  playButton.onclick = () => audio.paused ? playAudio() : audio.pause();
  document.getElementById("meditation-rewind").onclick = () => { audio.currentTime = Math.max(0, audio.currentTime - 15); };
  document.getElementById("meditation-forward").onclick = () => { audio.currentTime = Math.min(audio.duration || 0, audio.currentTime + 15); };
  document.getElementById("meditation-previous").onclick = () => changeTrack(-1);
  document.getElementById("meditation-next").onclick = () => changeTrack(1);
  document.getElementById("meditation-autoplay").onchange = event => { state.meditationAutoplay = event.currentTarget.checked; };
  document.getElementById("back-to-meditation").onclick = () => navigateTo("meditation");

  if (state.autoplaySelectedTrack) {
    state.autoplaySelectedTrack = false;
    playAudio();
  }
}

function stopActiveMeditationAudio() {
  if (!activeMeditationAudio) return;
  activeMeditationAudio.pause();
  activeMeditationAudio = null;
}

function startEmergencyCountdown(sessionId, emergencyContact) {
  clearEmergencyCountdown();
  emergencyCountdown = 20;
  emergencyCallPending = false;
  emergencyAutoCallCanceled = false;
  emergencyFlowAbandoned = false;

  const callNow = document.getElementById("emergency-call-now");
  const cancel = document.getElementById("emergency-cancel");
  callNow.onclick = () => triggerEmergencyCall(sessionId, emergencyContact);
  cancel.onclick = () => {
    clearEmergencyCountdown();
    emergencyAutoCallCanceled = true;
    document.getElementById("emergency-countdown-message").textContent = "Automatic call countdown stopped.";
    document.getElementById("emergency-status").textContent = "Automatic call canceled. You can still call your emergency contact manually.";
    cancel.disabled = true;
    document.getElementById("emergency-manual-call").classList.remove("hidden");
  };
  document.getElementById("emergency-record-start").onclick = () => startEmergencyVoiceRecording(sessionId, emergencyContact);
  document.getElementById("emergency-record-stop").onclick = stopEmergencyVoiceRecording;
  document.getElementById("emergency-record-cancel").onclick = cancelEmergencyVoiceRecording;
  resumeEmergencyCountdown(sessionId, emergencyContact);
}

function resumeEmergencyCountdown(sessionId, emergencyContact) {
  if (emergencyTimer || emergencyCallPending || emergencyAutoCallCanceled) return;
  if (emergencyCountdown <= 0) {
    triggerEmergencyCall(sessionId, emergencyContact);
    return;
  }
  const countdownMessage = document.getElementById("emergency-countdown-message");
  if (countdownMessage) {
    countdownMessage.innerHTML = `An automated call will be placed to your emergency contact in <strong><span id="emergency-countdown">${emergencyCountdown}</span> seconds</strong>, unless you cancel.`;
  }
  emergencyTimer = setInterval(() => {
    emergencyCountdown -= 1;
    const countdown = document.getElementById("emergency-countdown");
    if (countdown) countdown.textContent = String(emergencyCountdown);
    if (emergencyCountdown <= 0) triggerEmergencyCall(sessionId, emergencyContact);
  }, 1000);
}

function updateEmergencyRecordingControls(mode) {
  const start = document.getElementById("emergency-record-start");
  const stop = document.getElementById("emergency-record-stop");
  const cancelRecording = document.getElementById("emergency-record-cancel");
  const callNow = document.getElementById("emergency-call-now");
  const cancelAuto = document.getElementById("emergency-cancel");
  const active = mode === "recording" || mode === "uploading";
  start?.classList.toggle("hidden", active || mode === "complete");
  stop?.classList.toggle("hidden", mode !== "recording");
  cancelRecording?.classList.toggle("hidden", mode !== "recording");
  if (callNow) callNow.disabled = active || mode === "complete";
  if (cancelAuto) cancelAuto.disabled = active || mode === "complete" || emergencyAutoCallCanceled;
}

async function startEmergencyVoiceRecording(sessionId, emergencyContact) {
  if (!navigator.mediaDevices?.getUserMedia || typeof MediaRecorder === "undefined") {
    toast("Voice recording is not supported by this browser.", "error");
    return;
  }

  const tokenAtStart = state.token;
  clearEmergencyCountdown();
  document.getElementById("emergency-countdown-message").textContent = "Call countdown paused while you record your message.";
  document.getElementById("emergency-status").textContent = "Requesting microphone permission...";
  updateEmergencyRecordingControls("uploading");

  try {
    emergencyMediaStream = await navigator.mediaDevices.getUserMedia({ audio: true });
    if (emergencyFlowAbandoned || state.token !== tokenAtStart) {
      emergencyMediaStream.getTracks().forEach(track => track.stop());
      emergencyMediaStream = null;
      return;
    }
    const mimeTypes = ["audio/mp4", "audio/webm;codecs=opus", "audio/webm", "audio/ogg;codecs=opus", "audio/ogg"];
    const mimeType = mimeTypes.find(type => MediaRecorder.isTypeSupported?.(type));
    emergencyMediaRecorder = mimeType
      ? new MediaRecorder(emergencyMediaStream, { mimeType })
      : new MediaRecorder(emergencyMediaStream);
    emergencyAudioChunks = [];
    cancelEmergencyRecording = false;
    emergencyRecordingFailure = "";

    emergencyMediaRecorder.addEventListener("dataavailable", event => {
      if (event.data.size > 0) emergencyAudioChunks.push(event.data);
    });
    emergencyMediaRecorder.addEventListener("error", () => {
      emergencyRecordingFailure = "The microphone recording failed. Please try again.";
      cancelEmergencyRecording = true;
      if (emergencyMediaRecorder?.state === "recording") emergencyMediaRecorder.stop();
    });
    emergencyMediaRecorder.addEventListener("stop", async () => {
      const recorder = emergencyMediaRecorder;
      const chunks = emergencyAudioChunks;
      const canceled = cancelEmergencyRecording;
      const recordingFailure = emergencyRecordingFailure;
      emergencyMediaRecorder = null;
      emergencyAudioChunks = [];
      emergencyMediaStream?.getTracks().forEach(track => track.stop());
      emergencyMediaStream = null;
      emergencyRecordingFailure = "";

      if (emergencyFlowAbandoned) {
        emergencyFlowAbandoned = false;
        return;
      }

      if (canceled) {
        updateEmergencyRecordingControls("idle");
        const status = document.getElementById("emergency-status");
        status.textContent = recordingFailure || "Recording canceled.";
        status.classList.toggle("error", Boolean(recordingFailure));
        if (!emergencyAutoCallCanceled) resumeEmergencyCountdown(sessionId, emergencyContact);
        return;
      }

      const mime = recorder?.mimeType || chunks[0]?.type || "audio/webm";
      const recording = new Blob(chunks, { type: mime });
      if (!recording.size) {
        updateEmergencyRecordingControls("idle");
        document.getElementById("emergency-status").textContent = "No audio was captured. Please record again.";
        document.getElementById("emergency-status").classList.add("error");
        if (!emergencyAutoCallCanceled) resumeEmergencyCountdown(sessionId, emergencyContact);
        return;
      }

      const extension = mime.includes("mp4") ? "m4a" : mime.includes("ogg") ? "ogg" : "webm";
      await sendEmergencyAudio(sessionId, emergencyContact, recording, `emergency.${extension}`, true);
    });
    emergencyMediaRecorder.start();
    document.getElementById("emergency-status").textContent = "Recording... Stop and send when your message is ready.";
    document.getElementById("emergency-status").classList.remove("error");
    updateEmergencyRecordingControls("recording");
  } catch (error) {
    emergencyMediaStream?.getTracks().forEach(track => track.stop());
    emergencyMediaStream = null;
    emergencyMediaRecorder = null;
    updateEmergencyRecordingControls("idle");
    document.getElementById("emergency-status").textContent = `Microphone unavailable: ${error.message}`;
    document.getElementById("emergency-status").classList.add("error");
    if (!emergencyAutoCallCanceled) resumeEmergencyCountdown(sessionId, emergencyContact);
  }
}

function stopEmergencyVoiceRecording() {
  if (emergencyMediaRecorder?.state === "recording") emergencyMediaRecorder.stop();
}

function cancelEmergencyVoiceRecording() {
  if (!emergencyMediaRecorder) return;
  cancelEmergencyRecording = true;
  emergencyRecordingFailure = "";
  if (emergencyMediaRecorder.state === "recording") {
    emergencyMediaRecorder.stop();
  } else {
    emergencyMediaStream?.getTracks().forEach(track => track.stop());
    emergencyMediaStream = null;
    emergencyMediaRecorder = null;
    updateEmergencyRecordingControls("idle");
  }
}

function stopEmergencyRecordingForLogout() {
  emergencyFlowAbandoned = true;
  if (!emergencyMediaRecorder) {
    emergencyMediaStream?.getTracks().forEach(track => track.stop());
    emergencyMediaStream = null;
    return;
  }
  emergencyFlowAbandoned = true;
  cancelEmergencyRecording = true;
  if (emergencyMediaRecorder.state === "recording") {
    emergencyMediaRecorder.stop();
  } else {
    emergencyMediaStream?.getTracks().forEach(track => track.stop());
    emergencyMediaStream = null;
    emergencyMediaRecorder = null;
  }
}

async function triggerEmergencyCall(sessionId, emergencyContact) {
  const fallbackMessage = new Blob([], { type: "audio/mp4" });
  return sendEmergencyAudio(sessionId, emergencyContact, fallbackMessage, "emergency.m4a", false);
}

async function sendEmergencyAudio(sessionId, emergencyContact, audioFile, fileName, isVoiceRecording) {
  if (emergencyCallPending) return;
  clearEmergencyCountdown();
  emergencyCallPending = true;

  const countdownMessage = document.getElementById("emergency-countdown-message");
  const status = document.getElementById("emergency-status");
  const callNow = document.getElementById("emergency-call-now");
  if (countdownMessage) countdownMessage.textContent = "Emergency call requested.";
  if (status) status.textContent = isVoiceRecording ? "Sending your voice message..." : "Sending emergency alert...";
  updateEmergencyRecordingControls("uploading");

  const body = new FormData();
  body.append("audio", audioFile, fileName);
  body.append("session_id", String(sessionId));

  try {
    const result = await api("voice-emergency", { method: "POST", body });
    if (result.data?.call_initiated) {
      if (status) status.textContent = `Emergency call initiated to ${emergencyContact}.`;
      if (status) status.classList.add("success");
      emergencyAutoCallCanceled = true;
      updateEmergencyRecordingControls("complete");
    } else {
      emergencyCallPending = false;
      if (status) status.textContent = "The backend could not initiate the call. Please contact your emergency person manually.";
      if (status) status.classList.add("error");
      if (callNow) {
        callNow.disabled = false;
        callNow.textContent = "Retry emergency call";
      }
      updateEmergencyRecordingControls("idle");
      document.getElementById("emergency-manual-call")?.classList.remove("hidden");
    }
  } catch (error) {
    emergencyCallPending = false;
    if (status) status.textContent = `Emergency call failed: ${error.message}`;
    if (status) status.classList.add("error");
    if (callNow) {
      callNow.disabled = false;
      callNow.textContent = "Retry emergency call";
    }
    updateEmergencyRecordingControls("idle");
    document.getElementById("emergency-manual-call")?.classList.remove("hidden");
  }
}

async function historyPage() {
  state.route = "history";
  shell("Stress History", `<div class="loading">Loading history...</div>`);
  try {
    const result = await api("stress-history");
    const history = result.data.history || [];
    shell("Stress History", `
      <div class="page-heading"><div><h1>Assessment history</h1><p>${history.length} recorded assessment${history.length === 1 ? "" : "s"}</p></div></div>
      <article class="card table-wrap">
        ${history.length ? `<table>
          <thead><tr><th>Date</th><th>Stress level</th><th>Score</th><th>Session</th></tr></thead>
          <tbody>${history.map(item => `<tr>
            <td>${formatDate(item.date)}</td>
            <td><span class="pill ${escapeHtml(item.level)}">${escapeHtml(item.level)}</span></td>
            <td><strong>${escapeHtml(item.score)} / 100</strong></td>
            <td>#${escapeHtml(item.session_id)}</td>
          </tr>`).join("")}</tbody>
        </table>` : `<div class="loading" style="min-height:220px">No assessment history yet.</div>`}
      </article>`);
  } catch (error) {
    shell("Stress History", `<div class="card"><h3>Unable to load history</h3><p>${escapeHtml(error.message)}</p></div>`);
  }
}

async function adminPage() {
  state.route = "admin";
  shell("Admin Overview", `<div class="loading">Loading company overview...</div>`);
  try {
    const result = await api("admin-dashboard-minimal");
    const data = result.data;
    shell("Admin Overview", `
      <div class="page-heading"><div><h1>Company overview</h1><p>MindGuard activity for your organization</p></div></div>
      <div class="grid three">
        <article class="card metric">Total users<strong>${escapeHtml(data.totalUsers)}</strong></article>
        <article class="card metric">Recent active users<strong>${escapeHtml(data.activeUsers)}</strong></article>
        <article class="card metric">Completed reports<strong>${escapeHtml(data.reports)}</strong></article>
      </div>
      <div class="grid two" style="margin-top:18px">
        <article class="card"><h3>High-stress alerts</h3><div class="score" style="color:#991b1b">${escapeHtml(data.highAlerts)}</div></article>
        <article class="card"><h3>Recent users</h3>
          ${(data.recentUsers || []).map(user => `
            <div class="activity-row"><div><strong>${escapeHtml(user.name)}</strong><div class="metric">${escapeHtml(user.email)}</div></div><span class="pill ${escapeHtml(user.status)}">${escapeHtml(user.status)}</span></div>`).join("") || `<div class="metric">No users yet</div>`}
        </article>
      </div>`);
  } catch (error) {
    shell("Admin Overview", `<div class="card"><h3>Unable to load overview</h3><p>${escapeHtml(error.message)}</p></div>`);
  }
}

async function adminUsersPage(page = 1, search = "", department = "") {
  state.route = "admin-users";
  shell("Company Users", `<div class="loading">Loading users...</div>`);
  try {
    const params = new URLSearchParams({
      action: "users",
      page: String(page),
      limit: "50",
      search,
      department
    });
    const result = await api(`admin-dashboard-minimal?${params.toString()}`);
    const users = result.data.users || [];
    const pagination = result.data.pagination || {};
    shell("Company Users", `
      <div class="page-heading"><div><h1>Users</h1><p>${escapeHtml(pagination.total_users ?? users.length)} registered users</p></div></div>
      <form class="card filter-bar" id="admin-users-filters">
        <div class="field"><label for="user-search">Search users</label><input id="user-search" name="search" value="${escapeHtml(search)}" placeholder="Name, email, department, employee ID" /></div>
        <div class="field"><label for="user-department">Department</label><select id="user-department" name="department">
          <option value="">All Departments</option>
          ${ADMIN_DEPARTMENTS.map(item => `<option value="${escapeHtml(item)}" ${department === item ? "selected" : ""}>${escapeHtml(item)}</option>`).join("")}
        </select></div>
        <button class="primary-btn filter-submit" type="submit">Search</button>
      </form>
      <article class="card table-wrap">
        ${users.length ? `<table>
          <thead><tr><th>Name</th><th>Email</th><th>Department</th><th>Employee ID</th><th>Status</th><th>Joined</th></tr></thead>
          <tbody>${users.map(user => `<tr>
            <td><button class="user-link" data-user-id="${escapeHtml(user.id)}">${escapeHtml(user.full_name)}</button></td>
            <td>${escapeHtml(user.email)}</td>
            <td>${escapeHtml(user.department)}</td>
            <td>${escapeHtml(user.employee_id)}</td>
            <td><span class="pill Low">${escapeHtml(user.status)}</span></td>
            <td>${formatDate(user.created_at)}</td>
          </tr>`).join("")}</tbody>
        </table>` : `<div class="loading" style="min-height:220px">No users match these filters.</div>`}
      </article>`);
    const filterForm = document.getElementById("admin-users-filters");
    filterForm.onsubmit = event => {
      event.preventDefault();
      const filters = new FormData(filterForm);
      adminUsersPage(1, String(filters.get("search") || "").trim(), String(filters.get("department") || ""));
    };
    document.querySelectorAll("[data-user-id]").forEach(button => {
      button.onclick = () => {
        const userId = button.dataset.userId;
        if (/^\d+$/.test(userId)) location.hash = `#admin-user/${userId}`;
      };
    });
    const paginationBar = document.createElement("div");
    paginationBar.className = "pagination-bar";
    paginationBar.innerHTML = `
      <span>Page ${escapeHtml(pagination.current_page ?? page)} of ${escapeHtml(pagination.total_pages ?? 1)}</span>
      <div>
        <button class="secondary-btn" id="users-prev" ${pagination.has_prev ? "" : "disabled"}>Previous</button>
        <button class="secondary-btn" id="users-next" ${pagination.has_next ? "" : "disabled"}>Next</button>
      </div>`;
    document.querySelector(".content").appendChild(paginationBar);
    document.getElementById("users-prev").onclick = () => adminUsersPage(page - 1, search, department);
    document.getElementById("users-next").onclick = () => adminUsersPage(page + 1, search, department);
  } catch (error) {
    shell("Company Users", `<div class="card"><h3>Unable to load users</h3><p>${escapeHtml(error.message)}</p></div>`);
  }
}

async function adminUserDetailsPage(userId) {
  state.route = "admin-users";
  shell("User Chat History", `<div class="loading">Loading user assessment history...</div>`);
  try {
    const result = await api(`admin-user-chat-history/${encodeURIComponent(userId)}`);
    const data = result.data;
    const user = data.user_info;
    const statistics = data.statistics || {};
    const sessions = data.chat_history || [];

    shell("User Chat History", `
      <div class="page-heading">
        <div><h1>${escapeHtml(user.name)}</h1><p>${escapeHtml(user.department)} · Employee ID: ${escapeHtml(user.employee_id)}</p></div>
        <button class="secondary-btn" id="back-to-users">Back to users</button>
      </div>
      <div class="grid three">
        <article class="card metric">Total sessions<strong>${escapeHtml(statistics.total_sessions ?? sessions.length)}</strong></article>
        <article class="card metric">Completed sessions<strong>${escapeHtml(statistics.completed_sessions ?? 0)}</strong></article>
        <article class="card metric">High-stress sessions<strong>${escapeHtml(statistics.high_stress_sessions ?? 0)}</strong></article>
      </div>
      <article class="card" style="margin-top:18px">
        <h3>Assessment Sessions</h3>
        ${sessions.length ? sessions.map(session => {
          const level = String(session.stress_level || "").toLowerCase();
          const levelClass = level ? level[0].toUpperCase() + level.slice(1) : "";
          return `<div class="activity-row session-row">
            <div>
              <strong>${escapeHtml(session.date)} · ${escapeHtml(session.time)}</strong>
              <div class="session-meta">
                <span class="pill ${escapeHtml(levelClass)}">${escapeHtml(session.stress_level)}</span>
                <span>${escapeHtml(session.status)}</span>
                <span>Score: ${escapeHtml(session.total_score)} / 100</span>
                ${session.is_high_stress_triggered ? `<span class="emergency-flag">Emergency triggered</span>` : ""}
              </div>
            </div>
            <button class="secondary-btn" data-session-id="${escapeHtml(session.session_id)}">View details</button>
          </div>`;
        }).join("") : `<div class="loading" style="min-height:180px">No assessment sessions for this user.</div>`}
      </article>`);
    document.getElementById("back-to-users").onclick = () => location.hash = "#admin-users";
    document.querySelectorAll("[data-session-id]").forEach(button => {
      button.onclick = () => {
        const sessionId = button.dataset.sessionId;
        if (/^\d+$/.test(sessionId)) location.hash = `#admin-session/${sessionId}/${user.id}`;
      };
    });
  } catch (error) {
    shell("User Chat History", `<div class="card"><h3>Unable to load user history</h3><p>${escapeHtml(error.message)}</p><button class="secondary-btn" id="back-to-users">Back to users</button></div>`);
    document.getElementById("back-to-users").onclick = () => location.hash = "#admin-users";
  }
}

async function adminSessionDetailsPage(sessionId, userId) {
  state.route = "admin-users";
  shell("Session Details", `<div class="loading">Loading assessment responses...</div>`);
  try {
    const result = await api(`admin-session-details/${encodeURIComponent(sessionId)}`);
    const data = result.data;
    const session = data.session_info;
    const questions = data.questions_and_answers || [];
    const level = String(session.final_level || "").toLowerCase();
    const levelClass = level ? level[0].toUpperCase() + level.slice(1) : "";

    shell("Session Details", `
      <div class="page-heading">
        <div><h1>Assessment session #${escapeHtml(session.session_id)}</h1><p>${escapeHtml(session.user_name)} · ${escapeHtml(session.department)} · ${escapeHtml(session.employee_id)}</p></div>
        <button class="secondary-btn" id="back-to-user">Back to user</button>
      </div>
      <div class="grid three">
        <article class="card metric">Stress score<strong>${escapeHtml(session.total_score)} / 100</strong></article>
        <article class="card metric">Stress level<strong><span class="pill ${escapeHtml(levelClass)}">${escapeHtml(session.final_level)}</span></strong></article>
        <article class="card metric">Session status<strong>${escapeHtml(session.status)}</strong></article>
      </div>
      <article class="card session-info-card">
        <div><span class="metric">Started</span><strong>${escapeHtml(session.start_time)}</strong></div>
        <div><span class="metric">Ended</span><strong>${escapeHtml(session.end_time || "In progress")}</strong></div>
        <div><span class="metric">Duration</span><strong>${escapeHtml(session.duration)}</strong></div>
        <div><span class="metric">Emergency</span><strong>${session.emergency_triggered ? `Triggered${session.emergency_time ? ` · ${escapeHtml(session.emergency_time)}` : ""}` : "No"}</strong></div>
      </article>
      <article class="card" style="margin-top:18px">
        <h3>Assessment Responses (${escapeHtml(data.total_questions ?? questions.length)})</h3>
        ${questions.length ? questions.map(item => `
          <div class="question-answer">
            <strong>Question ${escapeHtml(item.question_order)}</strong>
            <p>${escapeHtml(item.question_text)}</p>
            <span class="answer-label">Answer: ${escapeHtml(item.user_answer)}</span>
          </div>`).join("") : `<div class="loading" style="min-height:140px">No responses recorded for this session.</div>`}
      </article>`);
    document.getElementById("back-to-user").onclick = () => {
      if (/^\d+$/.test(String(userId || ""))) location.hash = `#admin-user/${userId}`;
      else location.hash = "#admin-users";
    };
  } catch (error) {
    shell("Session Details", `<div class="card"><h3>Unable to load session</h3><p>${escapeHtml(error.message)}</p><button class="secondary-btn" id="back-to-user">Back to user</button></div>`);
    document.getElementById("back-to-user").onclick = () => {
      if (/^\d+$/.test(String(userId || ""))) location.hash = `#admin-user/${userId}`;
      else location.hash = "#admin-users";
    };
  }
}

async function adminAlertsPage() {
  state.route = "admin-alerts";
  shell("Stress Alerts", `<div class="loading">Loading company alerts...</div>`);
  try {
    const result = await api("admin-alerts");
    const data = result.data;
    const statistics = data.statistics || {};
    const alerts = data.alerts || [];

    shell("Stress Alerts", `
      <div class="page-heading">
        <div><h1>Stress alerts</h1><p>Latest medium- and high-stress results in your company</p></div>
      </div>
      <div class="grid three">
        <article class="card metric">Total alerts<strong>${escapeHtml(statistics.total_alerts ?? alerts.length)}</strong></article>
        <article class="card metric">High stress<strong>${escapeHtml(statistics.high_stress_count ?? 0)}</strong></article>
        <article class="card metric">Medium stress<strong>${escapeHtml(statistics.medium_stress_count ?? 0)}</strong></article>
      </div>
      <article class="card table-wrap" style="margin-top:18px">
        ${alerts.length ? `<table>
          <thead><tr><th>User</th><th>Department</th><th>Employee ID</th><th>Level</th><th>Score</th><th>Assessment date</th><th>Emergency</th></tr></thead>
          <tbody>${alerts.map(alert => {
            const level = String(alert.stress_level || "").toLowerCase();
            const levelClass = level ? level[0].toUpperCase() + level.slice(1) : "";
            return `<tr>
              <td><strong>${escapeHtml(alert.name)}</strong></td>
              <td>${escapeHtml(alert.department)}</td>
              <td>${escapeHtml(alert.employee_id)}</td>
              <td><span class="pill ${escapeHtml(levelClass)}">${escapeHtml(alert.stress_level)}</span></td>
              <td>${escapeHtml(alert.total_score)} / 100</td>
              <td>${formatDate(alert.calculated_at)}</td>
              <td>${alert.triggered_emergency ? "Triggered" : "No"}</td>
            </tr>`;
          }).join("")}</tbody>
        </table>` : `<div class="loading" style="min-height:220px">No medium- or high-stress alerts for your company.</div>`}
      </article>`);
  } catch (error) {
    shell("Stress Alerts", `<div class="card"><h3>Unable to load alerts</h3><p>${escapeHtml(error.message)}</p><button class="secondary-btn" id="retry-alerts">Try again</button></div>`);
    document.getElementById("retry-alerts").onclick = adminAlertsPage;
  }
}

async function adminAnalyticsPage() {
  state.route = "admin-analytics";
  shell("Company Analytics", `<div class="loading">Loading weekly analytics...</div>`);
  try {
    const result = await api("admin-analytics");
    const data = result.data;
    const overview = data.weekly_overview || {};
    const departments = data.department_stats || [];

    shell("Company Analytics", `
      <div class="page-heading">
        <div><h1>Company analytics</h1><p>Weekly wellbeing overview · Since ${formatDate(data.week_start_date)}</p></div>
      </div>
      <div class="grid three">
        <article class="card metric">Assessments this week<strong>${escapeHtml(overview.total_assessments ?? 0)}</strong></article>
        <article class="card metric">High-stress users<strong>${escapeHtml(overview.high_stress_users ?? 0)}</strong></article>
        <article class="card metric">Average stress score<strong>${escapeHtml(overview.average_stress_score ?? 0)} / 100</strong></article>
      </div>
      <article class="card" style="margin-top:18px">
        <h3>Department wellbeing</h3>
        <p class="metric">Most active department: <strong class="inline-metric">${escapeHtml(overview.most_active_department || "N/A")}</strong></p>
        ${departments.length ? `<div class="table-wrap">
          <table>
            <thead><tr><th>Department</th><th>Users assessed</th><th>Average score</th><th>Stress level</th></tr></thead>
            <tbody>${departments.map(department => {
              const score = Math.max(0, Math.min(100, Number(department.average_score) || 0));
              const level = String(department.stress_level || "").toLowerCase();
              const levelClass = level ? level[0].toUpperCase() + level.slice(1) : "";
              return `<tr>
                <td><strong>${escapeHtml(department.name)}</strong></td>
                <td>${escapeHtml(department.user_count)}</td>
                <td><div class="score-cell"><span>${escapeHtml(department.average_score)} / 100</span><span class="score-track"><span style="width:${score}%"></span></span></div></td>
                <td><span class="pill ${escapeHtml(levelClass)}">${escapeHtml(department.stress_level)}</span></td>
              </tr>`;
            }).join("")}</tbody>
          </table>
        </div>` : `<div class="loading" style="min-height:160px">No department assessment data for this period.</div>`}
      </article>`);
  } catch (error) {
    shell("Company Analytics", `<div class="card"><h3>Unable to load analytics</h3><p>${escapeHtml(error.message)}</p><button class="secondary-btn" id="retry-analytics">Try again</button></div>`);
    document.getElementById("retry-analytics").onclick = adminAnalyticsPage;
  }
}

async function profilePage() {
  state.route = "profile";
  shell("Profile", `<div class="loading">Loading profile...</div>`);
  try {
    const result = await api("profile");
    const profile = result.data;
    shell("Profile", `
      <div class="page-heading"><div><h1>Your profile</h1><p>Keep your information up to date.</p></div></div>
      <article class="card profile-card">
        <form id="profile-form" class="form-grid mobile-form">
          <h3 class="form-section-title">Edit Profile</h3>
          <div class="field"><label>Full Name</label><input name="full_name" value="${escapeHtml(profile.full_name)}" required /></div>
          <div class="field"><label>Age</label><input name="age" type="number" value="${profile.age ?? ""}" /></div>
          <div class="field"><label>Gender</label><input name="gender" value="${escapeHtml(profile.gender)}" /></div>
          <h3 class="form-section-title">Company Info</h3>
          <div class="field"><label>Company Name</label><input name="company_name" value="${escapeHtml(profile.company_name)}" /></div>
          <div class="field"><label>Employee ID</label><input name="employee_id" value="${escapeHtml(profile.employee_id)}" /></div>
          <div class="field"><label>Department</label><input name="department" value="${escapeHtml(profile.department)}" /></div>
          <div class="field"><label>Company ID</label><input name="company_id" value="${escapeHtml(profile.company_id)}" /></div>
          <h3 class="form-section-title">Emergency Contact</h3>
          <div class="field"><label>Contact Name</label><input name="emergency_contact_name" value="${escapeHtml(profile.emergency_contact_name)}" /></div>
          <div class="field"><label>Contact Number</label><input name="emergency_contact_number" type="tel" value="${escapeHtml(profile.emergency_contact_number)}" /></div>
          <button class="primary-btn" type="submit">Save Changes</button>
        </form>
      </article>`);
    document.getElementById("profile-form").onsubmit = async event => {
      event.preventDefault();
      const payload = Object.fromEntries(new FormData(event.currentTarget));
      payload.age = payload.age ? Number(payload.age) : null;
      try {
        await api("profile", { method: "PUT", body: JSON.stringify(payload) });
        state.user.name = payload.full_name;
        localStorage.setItem("mindguard_user", JSON.stringify(state.user));
        toast("Profile updated.", "success");
        profilePage();
      } catch (error) {
        toast(error.message, "error");
      }
    };
  } catch (error) {
    shell("Profile", `<div class="card"><h3>Unable to load profile</h3><p>${escapeHtml(error.message)}</p></div>`);
  }
}

function route() {
  const hash = location.hash.replace("#", "") || "dashboard";
  if (hash !== "meditation-player") stopActiveMeditationAudio();
  if (!state.token && !["login", "register"].includes(hash)) {
    location.hash = "#login";
    return;
  }
  if (state.token && state.user?.role === "admin" && ["dashboard", "assessment", "meditation", "meditation-player", "history", "profile"].includes(hash)) {
    location.hash = "#admin";
    return;
  }
  if (hash === "login") authPage("login");
  else if (hash === "register") authPage("register");
  else if (hash === "admin") adminPage();
  else if (hash === "admin-users") adminUsersPage();
  else if (/^admin-user\/\d+$/.test(hash)) adminUserDetailsPage(hash.split("/")[1]);
  else if (/^admin-session\/\d+(\/\d+)?$/.test(hash)) {
    const [, sessionId, userId] = hash.match(/^admin-session\/(\d+)(?:\/(\d+))?$/);
    adminSessionDetailsPage(sessionId, userId);
  }
  else if (hash === "admin-alerts") adminAlertsPage();
  else if (hash === "admin-analytics") adminAnalyticsPage();
  else if (hash === "dashboard") dashboardPage();
  else if (hash === "assessment") assessmentPage();
  else if (hash === "meditation") meditationLibraryPage();
  else if (hash === "meditation-player") meditationPlayerPage();
  else if (hash === "history") historyPage();
  else if (hash === "profile") profilePage();
  else location.hash = "#dashboard";
}

window.addEventListener("hashchange", route);
route();
