const messagesContainer = document.getElementById("messagesContainer");
const chatForm = document.getElementById("chatForm");
const messageInput = document.getElementById("messageInput");
const sendBtn = document.getElementById("sendBtn");

let lastMessageId = 0;
let isPolling = false;
let userHasScrolledUp = false;

// Track if user scrolled up manually
messagesContainer.addEventListener("scroll", () => {
  const threshold = 60;
  const atBottom = messagesContainer.scrollHeight - messagesContainer.scrollTop - messagesContainer.clientHeight <= threshold;
  userHasScrolledUp = !atBottom;
});

// Render a single chat message
function createMessageElement(msg) {
  // Determine if this message was sent by the currently logged-in user
  const isMine = (msg.user_id && msg.user_id === CURRENT_USER.id) || (!msg.user_id && msg.username === CURRENT_USER.name);

  const rowDiv = document.createElement("div");
  rowDiv.className = `message-row ${isMine ? "is-mine" : "is-other"}`;
  rowDiv.id = `msg-${msg.id}`;

  // Avatar element
  const avatarWrapper = document.createElement("div");
  avatarWrapper.className = "msg-avatar-wrap";

  const firstLetter = (msg.username || "U").charAt(0).toUpperCase();

  if (msg.avatar && msg.avatar.trim() !== "") {
    const img = document.createElement("img");
    img.className = "msg-avatar";
    img.src = msg.avatar;
    img.alt = msg.username;
    img.referrerPolicy = "no-referrer";
    img.onerror = () => {
      img.remove();
      const fallback = document.createElement("div");
      fallback.className = "msg-avatar-fallback";
      fallback.textContent = firstLetter;
      avatarWrapper.appendChild(fallback);
    };
    avatarWrapper.appendChild(img);
  } else {
    const fallback = document.createElement("div");
    fallback.className = "msg-avatar-fallback";
    fallback.textContent = firstLetter;
    avatarWrapper.appendChild(fallback);
  }

  // Content wrapper (Sender Name, Bubble, Time)
  const contentWrapper = document.createElement("div");
  contentWrapper.className = "msg-content-wrap";

  if (!isMine) {
    const senderName = document.createElement("span");
    senderName.className = "msg-sender";
    senderName.textContent = msg.username;
    contentWrapper.appendChild(senderName);
  }

  const bubble = document.createElement("div");
  bubble.className = "msg-bubble";
  bubble.textContent = msg.message;
  contentWrapper.appendChild(bubble);

  const meta = document.createElement("span");
  meta.className = "msg-time";
  meta.textContent = msg.time || "";
  contentWrapper.appendChild(meta);

  // Layout order
  rowDiv.appendChild(avatarWrapper);
  rowDiv.appendChild(contentWrapper);

  return rowDiv;
}

// Fetch messages from fetch.php
async function loadMessages() {
  if (isPolling) return;
  isPolling = true;

  try {
    const response = await fetch(`fetch.php?last_id=${lastMessageId}`);
    if (!response.ok) {
      throw new Error(`HTTP error ${response.status}`);
    }

    const messages = await response.json();

    if (Array.isArray(messages) && messages.length > 0) {
      // Remove welcome box once real messages arrive
      const welcome = document.querySelector(".welcome-box");
      if (welcome && lastMessageId === 0) {
        welcome.remove();
      }

      messages.forEach(msg => {
        // Prevent duplicate rendering
        if (!document.getElementById(`msg-${msg.id}`)) {
          const el = createMessageElement(msg);
          messagesContainer.appendChild(el);
          lastMessageId = Math.max(lastMessageId, parseInt(msg.id, 10));
        }
      });

      // Auto-scroll if user has not scrolled up to read history
      if (!userHasScrolledUp) {
        messagesContainer.scrollTop = messagesContainer.scrollHeight;
      }
    }
  } catch (err) {
    console.error("Polling error:", err);
  } finally {
    isPolling = false;
  }
}

// Send message to send.php
async function handleSendMessage(e) {
  if (e) e.preventDefault();

  const text = messageInput.value.trim();
  if (!text) return;

  messageInput.value = "";
  sendBtn.disabled = true;

  try {
    const formData = new URLSearchParams();
    formData.append("csrf_token", CURRENT_USER.csrf || "");
    formData.append("message", text);

    const res = await fetch("send.php", {
      method: "POST",
      headers: { "Content-Type": "application/x-www-form-urlencoded" },
      body: formData.toString()
    });

    if (res.ok) {
      // Instantly load new message
      userHasScrolledUp = false;
      await loadMessages();
    } else {
      const data = await res.json();
      alert(data.error || "Failed to send message.");
    }
  } catch (err) {
    console.error("Send error:", err);
    alert("Connection error while sending message.");
  } finally {
    sendBtn.disabled = false;
    messageInput.focus();
  }
}

// Event Listeners
chatForm.addEventListener("submit", handleSendMessage);

// Initial Load & Regular 2s Polling
loadMessages();
setInterval(loadMessages, 2000);
