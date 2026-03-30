(function () {
  const form = document.getElementById('newsFilterForm');
  const wrapper = document.getElementById('newsFilterWrapper');
  const overlay = document.getElementById('newsFilterOverlay');
  if (!form || !overlay) return;

  const toggleLoading = (isLoading) => {
    if (isLoading) {
      overlay.classList.add('visible');
      wrapper.classList.add('loading');
    } else {
      overlay.classList.remove('visible');
      wrapper.classList.remove('loading');
    }
  };

  window.submitNewsFilter = function () {
    toggleLoading(true);
    form.submit();
  };

  const searchInput = document.getElementById('newsSearchInput');
  let debounceTimer = null;

  if (searchInput) {
    searchInput.addEventListener('input', function () {
      clearTimeout(debounceTimer);
      debounceTimer = setTimeout(function () {
        toggleLoading(true);
        form.submit();
      }, 400);
    });
  }

  window.addEventListener('pageshow', function () {
    toggleLoading(false);
  });
})();

