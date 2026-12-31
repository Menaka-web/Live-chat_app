/**
 * Shared 6-digit OTP input & countdown controller used by Auth (index.php)
 * and Profile Mobile Verification (profile.php).
 */
class OtpWidget {
  constructor(options) {
    this.container = options.container;
    this.inputs = Array.from(this.container.querySelectorAll(".otp-digit"));
    this.resendBtn = options.resendBtn;
    this.timerLabel = options.timerLabel;
    this.onComplete = options.onComplete || null;
    this.countdownInterval = null;
    this.bindEvents();
  }

  bindEvents() {
    this.inputs.forEach((input, idx) => {
      input.addEventListener("input", (e) => {
        const val = e.target.value.replace(/\D/g, "");
        if (val.length > 1) {
          this.fillFromString(val);
          return;
        }
        e.target.value = val;
        if (val && idx < this.inputs.length - 1) {
          this.inputs[idx + 1].focus();
        }
        if (this.getValue().length === 6 && typeof this.onComplete === "function") {
          this.onComplete(this.getValue());
        }
      });

      input.addEventListener("keydown", (e) => {
        if (e.key === "Backspace" && !e.target.value && idx > 0) {
          this.inputs[idx - 1].focus();
          this.inputs[idx - 1].value = "";
        }
      });

      input.addEventListener("paste", (e) => {
        e.preventDefault();
        const pasted = (e.clipboardData || window.clipboardData).getData("text");
        this.fillFromString(pasted);
      });
    });
  }

  fillFromString(str) {
    const digits = String(str).replace(/\D/g, "").slice(0, 6);
    this.inputs.forEach((inp, i) => {
      inp.value = digits[i] || "";
    });
    const focusIndex = Math.min(digits.length, this.inputs.length - 1);
    if (this.inputs[focusIndex]) {
      this.inputs[focusIndex].focus();
    }
    if (digits.length === 6 && typeof this.onComplete === "function") {
      this.onComplete(digits);
    }
  }

  getValue() {
    return this.inputs.map((inp) => inp.value.trim()).join("");
  }

  clear() {
    this.inputs.forEach((inp) => {
      inp.value = "";
    });
    if (this.inputs[0]) {
      this.inputs[0].focus();
    }
  }

  startCooldown(seconds) {
    this.stopCooldown();
    let remaining = parseInt(seconds, 10) || 30;
    if (this.resendBtn) this.resendBtn.disabled = true;

    const tick = () => {
      if (this.timerLabel) {
        this.timerLabel.textContent = remaining > 0 ? `Resend in ${remaining}s` : "";
      }
      if (remaining <= 0) {
        this.stopCooldown();
        if (this.resendBtn) this.resendBtn.disabled = false;
        return;
      }
      remaining -= 1;
    };

    tick();
    this.countdownInterval = setInterval(tick, 1000);
  }

  stopCooldown() {
    if (this.countdownInterval) {
      clearInterval(this.countdownInterval);
      this.countdownInterval = null;
    }
    if (this.timerLabel) {
      this.timerLabel.textContent = "";
    }
  }
}
