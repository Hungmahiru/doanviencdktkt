document.addEventListener("DOMContentLoaded", function () {
  const sidebarToggle = document.getElementById("sidebarToggle");
  const sidebar = document.getElementById("adminSidebar");
  const adminContent = document.querySelector(".admin-content");

  if (sidebarToggle && sidebar) {
    sidebarToggle.addEventListener("click", function () {
      if (window.innerWidth <= 768) {
        sidebar.classList.toggle("active");
      } else {
        sidebar.classList.toggle("collapsed");
        if (adminContent) {
          adminContent.classList.toggle("expanded");
        }

        const footer = document.querySelector(".admin-footer");
        if (footer) {
          if (sidebar.classList.contains("collapsed")) {
            footer.style.left = "0";
          } else {
            footer.style.left = "var(--sidebar-width)";
          }
        }
      }
    });
  }

  document.addEventListener("click", function (e) {
    if (window.innerWidth <= 768) {
      if (!sidebar.contains(e.target) && !sidebarToggle.contains(e.target)) {
        sidebar.classList.remove("active");
      }
    }
  });

  const adminUser = document.querySelector(".admin-user");
  const userDropdown = document.querySelector(".user-dropdown");
  let dropdownTimeout;

  if (adminUser && userDropdown) {
    adminUser.addEventListener("mouseenter", function () {
      clearTimeout(dropdownTimeout);
      userDropdown.style.opacity = "1";
      userDropdown.style.visibility = "visible";
      userDropdown.style.transform = "translateY(0)";
    });

    adminUser.addEventListener("mouseleave", function () {
      dropdownTimeout = setTimeout(function () {
        userDropdown.style.opacity = "0";
        userDropdown.style.visibility = "hidden";
        userDropdown.style.transform = "translateY(-10px)";
      }, 1000);
    });

    userDropdown.addEventListener("mouseenter", function () {
      clearTimeout(dropdownTimeout);
    });

    userDropdown.addEventListener("mouseleave", function () {
      dropdownTimeout = setTimeout(function () {
        userDropdown.style.opacity = "0";
        userDropdown.style.visibility = "hidden";
        userDropdown.style.transform = "translateY(-10px)";
      }, 800);
    });
  }

  const alerts = document.querySelectorAll(".alert");
  alerts.forEach((alert) => {
    setTimeout(() => {
      alert.style.transition = "opacity 0.5s";
      alert.style.opacity = "0";
      setTimeout(() => alert.remove(), 500);
    }, 5000);
  });

  const sendTypeSelect = document.getElementById("sendType");
  const toEmailGroup = document.getElementById("toEmailGroup");

  if (sendTypeSelect && toEmailGroup) {
    sendTypeSelect.addEventListener("change", function () {
      if (this.value === "all") {
        toEmailGroup.style.display = "none";
        toEmailGroup.querySelector("input").removeAttribute("required");
      } else {
        toEmailGroup.style.display = "block";
        toEmailGroup
          .querySelector("input")
          .setAttribute("required", "required");
      }
    });
  }
});

function showModal(modalId) {
  const modal = document.getElementById(modalId);
  if (modal) {
    modal.classList.add("active");
  }
}

function closeModal(modalId) {
  const modal = document.getElementById(modalId);
  if (modal) {
    modal.classList.remove("active");
  }
}

function editUser(userId) {
  window.location.href = `dashboard.php?page=users&edit=${userId}`;
}

window.onclick = function (event) {
  if (event.target.classList.contains("modal")) {
    event.target.classList.remove("active");
  }
};

if (typeof window.toggleQuickActions !== "function") {
  window.toggleQuickActions = function (event, menuId) {
    if (event && typeof event.stopPropagation === "function") {
      event.stopPropagation();
    }
    const menus = document.querySelectorAll(".quick-actions-menu");
    const target = document.getElementById(menuId);
    menus.forEach((menu) => {
      if (menu === target) {
        menu.classList.toggle("active");
      } else {
        menu.classList.remove("active");
      }
    });
  };
}

if (typeof window.openStudentChatbot !== "function") {
  window.openStudentChatbot = function () {
    const modal = document.getElementById("aiChatbotModal");
    if (modal) {
      modal.classList.add("active");
      const input = document.getElementById("chatbotInput");
      if (input) {
        input.focus();
      }
    } else {
      window.location.href = "dashboard.php?page=users";
    }
  };
}
