document.addEventListener("DOMContentLoaded", function () {
  const chatbotTrigger = document.getElementById("chatbotTrigger");
  const chatbotContainer = document.getElementById("chatbotContainer");
  const chatbotClose = document.getElementById("chatbotClose");
  const chatbotMessages = document.getElementById("chatbotMessages");
  const chatbotInput = document.getElementById("chatbotInput");
  const chatbotSend = document.getElementById("chatbotSend");

  if (!chatbotTrigger || !chatbotContainer) {
    return;
  }

  const CHATBOT_STORAGE_KEY = "chatbotConversationHistory";

  const normalizeText = (value) => {
    if (typeof value !== "string") {
      return "";
    }
    return value
      .toLowerCase()
      .normalize("NFD")
      .replace(/[\u0300-\u036f]/g, "")
      .replace(/đ/g, "d")
      .replace(/[^a-z0-9\s]/g, " ")
      .replace(/\s+/g, " ")
      .trim();
  };

  const rawTrainingData = Array.isArray(window.chatbotTrainingData)
    ? window.chatbotTrainingData
    : [];
  const trainingData = rawTrainingData
    .map((item) => {
      if (!item || typeof item !== "object") {
        return null;
      }
      const response =
        typeof item.response === "string" ? item.response.trim() : "";
      if (response === "") {
        return null;
      }
      const question = normalizeText(item.question || "");
      const keywords = Array.isArray(item.keywords)
        ? item.keywords.map(normalizeText).filter(Boolean)
        : [];
      return {
        question,
        keywords,
        response,
      };
    })
    .filter(Boolean);

  const fallbackMap = {
    "xin chao": "Xin chào! Tôi có thể giúp gì cho bạn về Đoàn trường?",
    "chao": "Xin chào! Tôi có thể giúp gì cho bạn?",
    "hello": "Xin chào! Tôi có thể giúp gì cho bạn?",
    "hi": "Xin chào! Tôi có thể giúp gì cho bạn?",
  };

  const fallbackPairs = Object.entries(fallbackMap).map(([key, value]) => [
    normalizeText(key),
    value,
  ]);
  const defaultFallback =
    "Xin lỗi, tôi chưa hiểu câu hỏi của bạn. Bạn có thể hỏi về: giới thiệu Đoàn trường, cơ cấu tổ chức, các khoa, hoạt động đoàn, đoàn phí, điểm rèn luyện, khen thưởng-kỷ luật, hoặc liên hệ. Nếu câu hỏi của bạn không có trong danh sách, tôi sẽ để AI trả lời cho bạn.";

  let isSending = false;
  let latestCards = [];
  let lastSuggestedCategories = [];
  let pendingNavigationCategory = null;
  let lastRequestedCategory = null;
  const affirmativeKeywords = [
    "co",
    "co mo",
    "mo giup",
    "mo giup toi",
    "mo giup minh",
    "mo di",
    "ok",
    "ok mo",
    "duoc",
    "mo nhe",
    "dong y",
  ];
  const navigationKeywordMap = {
    activities: [
      "mo hoat dong",
      "mo hoat dong moi nhat",
      "mo hoat dong nay",
      "xem hoat dong",
      "mo hoat dong giup",
      "hoat dong moi nhat",
    ],
    news: ["mo tin tuc", "xem tin tuc", "tin tuc moi nhat", "mo tin moi"],
    documents: [
      "mo tai lieu",
      "xem tai lieu",
      "tai lieu moi",
      "mo file tai lieu",
    ],
    students: [
      "mo sinh vien",
      "xem sinh vien",
      "mo mssv",
      "mo ma sinh vien",
      "mo thong tin sinh vien",
    ],
  };
  const categoryLabels = {
    activities: window.chatbotLang?.activityLabel || "Hoạt động",
    news: window.chatbotLang?.newsLabel || "Tin tức",
    documents: window.chatbotLang?.documentLabel || "Tài liệu",
    students: window.chatbotLang?.studentLabel || "Sinh viên",
  };
  let conversationHistory = [];
  let lastUserMessage = '';

  const isLoggedIn = window.chatbotIsLoggedIn === true;

  loadConversationHistory();

  chatbotTrigger.addEventListener("click", function () {
    chatbotContainer.classList.add("active");
    const hasMessage =
      chatbotMessages.children.length > 0 || conversationHistory.length > 0;
    if (!hasMessage) {
      addMessage("bot", "Xin chào! Tôi có thể giúp gì cho bạn?", {}, false);
    }
  });

  chatbotClose.addEventListener("click", function () {
    chatbotContainer.classList.remove("active");
  });

  chatbotSend.addEventListener("click", sendMessage);
  chatbotInput.addEventListener("keypress", function (e) {
    if (e.key === "Enter") {
      sendMessage();
    }
  });

  function sendMessage() {
    if (isSending) return;
    const message = chatbotInput.value.trim();
    if (!message) return;

    lastUserMessage = message;
    addMessage("user", message);
    chatbotInput.value = "";

    if (handleQuickNavigation(message)) {
      isSending = false;
      return;
    }

    requestGeminiResponse(message);
  }

  function addMessage(sender, text, options = {}, persist = true) {
    const messageDiv = document.createElement("div");
    messageDiv.className = `chatbot-message chatbot-message-${sender}`;

    if (Array.isArray(options.cards) && options.cards.length) {
      const cardsContainer = document.createElement("div");
      cardsContainer.className = "chatbot-cards";

      options.cards.forEach((card) => {
        if (!card) return;

        const cardDiv = document.createElement("div");
        cardDiv.className = "chatbot-card";

        if (card.image) {
          const img = document.createElement("img");
          img.src = card.image;
          img.alt = card.title || "";
          cardDiv.appendChild(img);
        }

        if (card.title) {
          const titleEl = document.createElement("h4");
          titleEl.textContent = card.title;
          cardDiv.appendChild(titleEl);
        }

        if (card.subtitle) {
          const subtitleEl = document.createElement("p");
          subtitleEl.className = "chatbot-card-subtitle";
          subtitleEl.textContent = card.subtitle;
          cardDiv.appendChild(subtitleEl);
        }

        if (card.meta) {
          const metaEl = document.createElement("p");
          metaEl.className = "chatbot-card-meta";
          metaEl.textContent = card.meta;
          cardDiv.appendChild(metaEl);
        }

        if (card.link) {
          const askButton = document.createElement("button");
          askButton.type = "button";
          askButton.className = "chatbot-card-action";
          askButton.textContent =
            window.chatbotLang?.askNavigate ||
            "Bạn có muốn tôi mở trang này không?";
          askButton.addEventListener("click", () => handleCardNavigation(card));
          cardDiv.appendChild(askButton);
        }

        cardsContainer.appendChild(cardDiv);
      });

      messageDiv.appendChild(cardsContainer);
    }

    if (text) {
      const textBlock = document.createElement("div");
      textBlock.className = "chatbot-message-text";
      textBlock.textContent = text;
      messageDiv.appendChild(textBlock);
    }

    if (Array.isArray(options.actions) && options.actions.length) {
      const actionsContainer = document.createElement("div");
      actionsContainer.className = "chatbot-actions";
      options.actions.forEach((action) => {
        if (!action || typeof action.handler !== "function") return;
        const button = document.createElement("button");
        button.type = "button";
        button.textContent = action.label || "Chọn";
        button.addEventListener("click", action.handler);
        actionsContainer.appendChild(button);
      });
      if (actionsContainer.children.length) {
        messageDiv.appendChild(actionsContainer);
      }
    }

    chatbotMessages.appendChild(messageDiv);
    chatbotMessages.scrollTop = chatbotMessages.scrollHeight;

    if (persist) {
      conversationHistory.push({
        sender,
        text,
        cards:
          Array.isArray(options.cards) && options.cards.length
            ? options.cards
            : null,
      });
      if (conversationHistory.length > 100) {
        conversationHistory = conversationHistory.slice(-80);
      }
      if (isLoggedIn) {
        saveConversationHistory();
      }
    }
  }

  function getBotResponse(message) {
    const normalized = normalizeText(message);

    if (normalized !== "") {
      for (const item of trainingData) {
        if (item.question && normalized.includes(item.question)) {
          return item.response;
        }
        if (
          item.keywords &&
          item.keywords.some((keyword) => normalized.includes(keyword))
        ) {
          return item.response;
        }
      }

      for (const [keyword, answer] of fallbackPairs) {
        if (keyword && normalized.includes(keyword)) {
          return answer;
        }
      }
    }

    return defaultFallback;
  }

  function handleQuickNavigation(message) {
    const normalized = normalizeText(message);
    if (!normalized) return false;

    for (const [category, keywords] of Object.entries(navigationKeywordMap)) {
      if (!Array.isArray(keywords) || !keywords.length) continue;
      const match = keywords.some((keyword) =>
        normalized.includes(normalizeText(keyword))
      );
      if (!match) continue;

      lastRequestedCategory = category;
      const targetCard = latestCards.find(
        (card) =>
          card &&
          card.category === category &&
          card.link &&
          typeof card.link === "string"
      );
      if (targetCard) {
        pendingNavigationCategory = null;
        lastRequestedCategory = null;
        openCardLink(targetCard.link);
        return true;
      }

      const infoCard = latestCards.find(
        (card) => card && card.category === category
      );
      if (infoCard) {
        pendingNavigationCategory = null;
        addMessage(
          "bot",
          window.chatbotLang?.noLinkAvailable ||
            "Thông tin đã hiển thị ngay trong cuộc trò chuyện, không có trang riêng để mở."
        );
        return true;
      }

      pendingNavigationCategory = category;
      break;
    }

    if (
      !pendingNavigationCategory &&
      affirmativeKeywords.some((keyword) => normalized.includes(keyword))
    ) {
      if (lastRequestedCategory) {
        const targetCardByIntent = latestCards.find(
          (card) =>
            card &&
            card.category === lastRequestedCategory &&
            card.link &&
            typeof card.link === "string"
        );
        if (targetCardByIntent) {
          pendingNavigationCategory = null;
          lastRequestedCategory = null;
          openCardLink(targetCardByIntent.link);
          return true;
        }
        pendingNavigationCategory = lastRequestedCategory;
        return false;
      }
      if (lastSuggestedCategories.length === 1) {
        const category = lastSuggestedCategories[0];
        const targetCard = latestCards.find(
          (card) =>
            card &&
            card.category === category &&
            card.link &&
            typeof card.link === "string"
        );
        if (targetCard) {
          pendingNavigationCategory = null;
          openCardLink(targetCard.link);
          return true;
        }
        pendingNavigationCategory = category;
        return false;
      }
      if (lastSuggestedCategories.length > 1) {
        const reminder = buildNavigationPrompt(latestCards);
        if (reminder) {
          addMessage("bot", reminder);
        }
        return true;
      }
    }

    return false;
  }

  function saveConversationHistory() {
    if (!isLoggedIn) {
      return;
    }
    
    try {
      localStorage.setItem(
        CHATBOT_STORAGE_KEY,
        JSON.stringify(conversationHistory)
      );
    } catch (error) {
    }
  }

  function saveMessageToDatabase(message, response) {
    if (!isLoggedIn) {
      return;
    }
    
    fetch('api/chatbot_messages.php', {
      method: 'POST',
      headers: {
        'Content-Type': 'application/json',
      },
      body: JSON.stringify({
        message: message,
        response: response
      })
    }).catch(() => {
    });
  }

  function loadConversationHistory() {
    if (!isLoggedIn) {
      localStorage.removeItem(CHATBOT_STORAGE_KEY);
      conversationHistory = [];
      return;
    }
    
    fetch('api/chatbot_messages.php')
      .then(response => response.json())
      .then(data => {
        if (data.success && Array.isArray(data.conversation)) {
          conversationHistory = data.conversation;
          data.conversation.forEach((msg) => {
            if (!msg || typeof msg !== "object") return;
            addMessage(
              msg.sender || "bot",
              msg.text || "",
              {
                cards: Array.isArray(msg.cards) ? msg.cards : undefined,
              },
              false
            );
          });
        }
      })
      .catch(() => {
        try {
          const stored = JSON.parse(
            localStorage.getItem(CHATBOT_STORAGE_KEY) || "[]"
          );
          if (Array.isArray(stored) && stored.length) {
            conversationHistory = stored;
            stored.forEach((msg) => {
              if (!msg || typeof msg !== "object") return;
              addMessage(
                msg.sender || "bot",
                msg.text || "",
                {
                  cards: Array.isArray(msg.cards) ? msg.cards : undefined,
                },
                false
              );
            });
          }
        } catch (error) {
          conversationHistory = [];
        }
      });
  }


  function requestGeminiResponse(message) {
    const apiUrl = window.chatbotApiEndpoint || "api/chatbot.php";
    if (!apiUrl) {
      const fallbackText = getBotResponse(lastUserMessage || message);
      addMessage("bot", fallbackText);
      if (isLoggedIn && lastUserMessage) {
        saveMessageToDatabase(lastUserMessage, fallbackText);
      }
      return;
    }

    const btnOriginal = chatbotSend.textContent;
    chatbotSend.textContent = window.chatbotLang?.generating || "...";
    chatbotSend.disabled = true;
    isSending = true;

    fetch(apiUrl, {
      method: "POST",
      headers: {
        "Content-Type": "application/json",
      },
      body: JSON.stringify({ prompt: lastUserMessage || message }),
    })
      .then(async (response) => {
        if (!response.ok) {
          throw new Error(await response.text());
        }
        return response.json();
      })
      .then((data) => {
        if (!data || !data.success || !data.text) {
          throw new Error("Invalid response");
        }
        const text = data.text.trim();
        const cards = buildCardsFromContext(data.context);
        latestCards = cards;

        const navPrompt =
          Array.isArray(cards) && cards.length
            ? buildNavigationPrompt(cards)
            : "";
        const combinedText =
          navPrompt && !text.includes(navPrompt)
            ? `${text}\n\n${navPrompt}`
            : text;

        addMessage("bot", combinedText, { cards });
        maybeAutoOpenPendingNavigation();
        if (isLoggedIn && lastUserMessage) {
          saveMessageToDatabase(lastUserMessage, combinedText);
        }
      })
      .catch(() => {
        latestCards = [];
        const fallback = getBotResponse(lastUserMessage || message);
        const fallbackText = fallback || window.chatbotLang?.error || "Error";
        addMessage("bot", fallbackText);
        if (isLoggedIn && lastUserMessage) {
          saveMessageToDatabase(lastUserMessage, fallbackText);
        }
      })
      .finally(() => {
        chatbotSend.textContent =
          btnOriginal || window.chatbotLang?.send || "Gửi";
        chatbotSend.disabled = false;
        isSending = false;
      });
  }


  function handleCardNavigation(card) {
    if (!card || !card.link) return;
    const confirmation =
      window.chatbotLang?.confirmNavigate ||
      `Bạn có muốn mở trang "${card.title || ""}" không?`;
    const wrapper = document.createElement("div");
    wrapper.className = "chatbot-message chatbot-message-bot";
    const textBlock = document.createElement("div");
    textBlock.className = "chatbot-message-text";
    textBlock.textContent = confirmation;
    wrapper.appendChild(textBlock);

    const actionsContainer = document.createElement("div");
    actionsContainer.className = "chatbot-actions";

    const yesBtn = document.createElement("button");
    yesBtn.type = "button";
    yesBtn.textContent = window.chatbotLang?.yes || "Có";
    yesBtn.addEventListener("click", () => {
      openCardLink(card.link);
      wrapper.remove();
    });
    actionsContainer.appendChild(yesBtn);

    const noBtn = document.createElement("button");
    noBtn.type = "button";
    noBtn.textContent = window.chatbotLang?.no || "Không";
    noBtn.addEventListener("click", () => {
      addMessage(
        "bot",
        window.chatbotLang?.cancelNavigate || "Okay, mình sẽ không mở trang đó."
      );
      wrapper.remove();
    });
    actionsContainer.appendChild(noBtn);

    wrapper.appendChild(actionsContainer);
    chatbotMessages.appendChild(wrapper);
    chatbotMessages.scrollTop = chatbotMessages.scrollHeight;
  }

  function openCardLink(url) {
    if (!url) return;
    window.location.assign(url);
    addMessage(
      "bot",
      window.chatbotLang?.navigating || "Mình đã mở trang cho bạn."
    );
  }

  function buildCardsFromContext(context) {
    if (!context || typeof context !== "object") return [];
    const cards = [];

    if (Array.isArray(context.news)) {
      context.news.forEach((item) => {
        if (!item || !item.title) return;
        cards.push({
          title: item.title,
          subtitle: formatDateLabel(item.upload_date),
          meta: window.chatbotLang?.newsLabel || "Tin tức",
          link: buildNewsLink(item),
          linkLabel: window.chatbotLang?.viewDetail || "Xem chi tiết",
          category: "news",
        });
      });
    }

    if (Array.isArray(context.documents)) {
      context.documents.forEach((item) => {
        if (!item || !item.tieu_de) return;
        cards.push({
          title: item.tieu_de,
          subtitle: formatDateLabel(item.ngay_dang),
          meta: window.chatbotLang?.documentLabel || "Tài liệu",
          image: buildPublicUploadUrl(item.hinh_anh || ""),
          link: buildDocumentLink(item),
          linkLabel: window.chatbotLang?.viewDocument || "Xem tài liệu",
          category: "documents",
        });
      });
    }

    if (Array.isArray(context.activities)) {
      context.activities.forEach((item) => {
        if (!item || !item.ten_hoatdong) return;
        const parts = [];
        if (item.ngay_dienra) parts.push(formatDateLabel(item.ngay_dienra));
        if (item.diem) parts.push(`+${item.diem} điểm`);
        cards.push({
          title: item.ten_hoatdong,
          subtitle: parts.join(" • "),
          meta: window.chatbotLang?.activityLabel || "Hoạt động",
          link: buildActivityLink(item.id),
          linkLabel: window.chatbotLang?.viewActivity || "Xem hoạt động",
          category: "activities",
        });
      });
    }

    if (Array.isArray(context.students)) {
      context.students.forEach((item) => {
        if (!item || !item.ma_sinhvien) return;
        cards.push({
          title: item.hoten || item.ma_sinhvien,
          subtitle: formatStudentSubtitle(item),
          meta: window.chatbotLang?.studentLabel || "Sinh viên",
          link: buildStudentLink(item),
          linkLabel: window.chatbotLang?.viewStudent || "Xem sinh viên",
          category: "students",
        });
      });
    }

    return cards;
  }

  function buildNavigationPrompt(cards) {
    if (!Array.isArray(cards) || !cards.length) {
      lastSuggestedCategories = [];
      return "";
    }
    const categories = [
      ...new Set(
        cards
          .filter((card) => card && card.link)
          .map((card) => card.category)
          .filter((category) => category && categoryLabels[category])
      ),
    ];
    if (!categories.length) return "";
    lastSuggestedCategories = categories;
    const options = categories.map((category) => categoryLabels[category]);
    return `Bạn muốn mở phần nào? Hãy nói hoặc gõ: "Mở ${options.join(
      '", "Mở '
    )}" nhé.`;
  }

  function maybeAutoOpenPendingNavigation() {
    if (!pendingNavigationCategory) return;
    const category = pendingNavigationCategory;
    const targetCard = latestCards.find(
      (card) =>
        card &&
        card.category === category &&
        card.link &&
        typeof card.link === "string"
    );
    if (targetCard) {
      pendingNavigationCategory = null;
      lastRequestedCategory = null;
      openCardLink(targetCard.link);
      return;
    }
    const infoCard = latestCards.find(
      (card) => card && card.category === category
    );
    if (infoCard) {
      pendingNavigationCategory = null;
      lastRequestedCategory = null;
      addMessage(
        "bot",
        window.chatbotLang?.noLinkAvailable ||
          "Thông tin đã hiển thị ngay trong cuộc trò chuyện, không có trang riêng để mở."
      );
      return;
    }
  }

  function buildNewsLink(item) {
    if (!item) return "";
    if (item.resolved_url) return item.resolved_url;
    const base = `${window.chatbotBaseUrl || ""}${
      window.chatbotNewsPath || ""
    }`;
    if (!item.id) return base;
    const separator = base.includes("?") ? "&" : "?";
    return `${base}${separator}id=${encodeURIComponent(item.id)}`;
  }

  function buildActivityLink(id) {
    if (!id) return "";
    const base = `${window.chatbotBaseUrl || ""}${
      window.chatbotActivitiesPath || ""
    }`;
    const separator = base.includes("?") ? "&" : "?";
    return `${base}${separator}highlight=${encodeURIComponent(id)}`;
  }

  function buildDocumentLink(item) {
    if (!item) return "";
    if (item.resolved_url) return item.resolved_url;
    const file = item.file_pdf || item.noi_dung || "";
    const url = buildPublicUploadUrl(file);
    if (url) return url;
    const base = `${window.chatbotBaseUrl || ""}${
      window.chatbotDocumentsPath || ""
    }`;
    const separator = base.includes("?") ? "&" : "?";
    if (item.id) {
      return `${base}${separator}id=${encodeURIComponent(item.id)}`;
    }
    return base;
  }

  function buildStudentLink(item) {
    if (!item) return "";
    return item.resolved_url || "";
  }

  function buildPublicUploadUrl(path) {
    if (!path) return "";
    if (/^https?:\/\//i.test(path)) {
      return path;
    }
    const normalized = String(path).replace(/^\/?(public|uploads)\//i, "");
    return `${window.chatbotBaseUrl || ""}public/uploads/${normalized}`;
  }

  function formatDateLabel(value) {
    if (!value) return "";
    const date = new Date(value);
    if (Number.isNaN(date.getTime())) {
      return value;
    }
    return date.toLocaleDateString("vi-VN");
  }

  function formatStudentSubtitle(item) {
    if (!item || typeof item !== "object") return "";
    const parts = [];
    if (item.ma_sinhvien) {
      parts.push(`MSSV: ${item.ma_sinhvien}`);
    }
    if (item.lop) {
      parts.push(`Lớp: ${item.lop}`);
    }
    if (item.khoa) {
      parts.push(`Khoa: ${item.khoa}`);
    }
    if (item.friendly_birthdate) {
      parts.push(`SN: ${item.friendly_birthdate}`);
    }
    if (item.friendly_gender) {
      parts.push(item.friendly_gender);
    }
    if (item.email) {
      parts.push(`Email: ${item.email}`);
    }
    if (item.sdt) {
      parts.push(`SĐT: ${item.sdt}`);
    }
    return parts.join(" • ");
  }

});
