document.addEventListener("DOMContentLoaded", () => {
  const form = document.getElementById("loginForm");
  if (!form) return;

  const submitBtn = document.getElementById("loginSubmitBtn");
  const btnText = submitBtn ? submitBtn.querySelector(".btn-text") : null;
  const btnLoader = submitBtn ? submitBtn.querySelector(".btn-loader") : null;
  const successAlert = document.getElementById("loginSuccessAlert");
  const successText = document.getElementById("loginSuccessText");
  const errorAlert = document.getElementById("loginErrorAlert");
  const errorText = document.getElementById("loginErrorText");

  const toggleSubmitting = (isSubmitting) => {
    if (!submitBtn) return;
    submitBtn.disabled = isSubmitting;
    if (btnText) btnText.style.display = isSubmitting ? "none" : "inline-flex";
    if (btnLoader) btnLoader.style.display = isSubmitting ? "inline-block" : "none";
  };

  const showMessage = (type, message) => {
    if (type === "success") {
      if (successText) successText.textContent = message;
      if (successAlert) {
        successAlert.hidden = false;
        successAlert.style.display = "block";
      }
      if (errorAlert) {
        errorAlert.hidden = true;
        errorAlert.style.display = "none";
      }
    } else {
      if (errorText) errorText.textContent = message;
      if (errorAlert) {
        errorAlert.hidden = false;
        errorAlert.style.display = "block";
      }
      if (successAlert) {
        successAlert.hidden = true;
        successAlert.style.display = "none";
      }
    }
  };

  form.addEventListener("submit", (event) => {
    event.preventDefault();

    toggleSubmitting(true);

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
          console.error("[login] parse error", error, text);
        }
        if (!response.ok || !data) {
          const fallback =
            (data && data.message) ||
            "Không thể đăng nhập lúc này. Vui lòng thử lại sau.";
          throw new Error(fallback);
        }
        return data;
      })
      .then((data) => {
        showMessage("success", data.message || "Đăng nhập thành công!");
        if (data.redirect) {
          setTimeout(() => {
            window.location.href = data.redirect;
          }, 800);
        }
      })
      .catch((error) => {
        console.warn("[login] failed", error);
        showMessage("error", error.message || "Sai thông tin đăng nhập.");
        toggleSubmitting(false);
      });
  });
});

