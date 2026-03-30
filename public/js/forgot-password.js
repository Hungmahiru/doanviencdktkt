document.addEventListener("DOMContentLoaded", () => {
  const form = document.querySelector(".forgot-form");
  if (!form) return;

  const submitBtn = form.querySelector("button[type='submit']");
  const successAlert = document.querySelector(".alert-success.forgot-alert");
  const errorAlert = document.querySelector(".alert-error.forgot-alert");

  const showAlert = (type, message) => {
    const alertEl = type === "success" ? successAlert : errorAlert;
    const otherEl = type === "success" ? errorAlert : successAlert;
    if (otherEl) {
      otherEl.hidden = true;
      otherEl.style.display = "none";
    }
    if (alertEl) {
      alertEl.hidden = false;
      alertEl.style.display = "flex";
      alertEl.querySelector("span").textContent = message;
    }
  };

  form.addEventListener("submit", (event) => {
    event.preventDefault();

    if (submitBtn) {
      submitBtn.disabled = true;
      submitBtn.classList.add("auth-submit-loading");
    }

    const formData = new FormData(form);
    fetch(window.location.href, {
      method: "POST",
      body: formData,
      headers: {
        "X-Requested-With": "XMLHttpRequest",
        Accept: "application/json",
      },
    })
      .then(async (response) => {
        const text = await response.text();
        let data = null;
        try {
          data = text ? JSON.parse(text) : null;
        } catch (error) {
          console.error("[forgot] parse error", error, text);
        }

        if (!response.ok || !data) {
          const message =
            (data && data.message) ||
            "Không thể xử lý yêu cầu lúc này. Vui lòng thử lại sau.";
          throw new Error(message);
        }

        return data;
      })
      .then((data) => {
        if (submitBtn) submitBtn.classList.remove("auth-submit-loading");
        showAlert("success", data.message || "Đã gửi mật khẩu mới tới email của bạn.");
        form.reset();
      })
      .catch((error) => {
        console.warn("[forgot] failed", error);
        showAlert("error", error.message || "Không thể xử lý yêu cầu lúc này.");
      })
      .finally(() => {
        if (submitBtn) {
          submitBtn.disabled = false;
          submitBtn.classList.remove("auth-submit-loading");
        }
      });
  });
});

