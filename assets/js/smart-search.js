(function ($) {
  $(document).ready(function () {
    const input = $(".search-field").first();
    if (!input.length) {
      return;
    }

    const box = $('<div id="wssb-suggest-box" class="wssb-suggest-box"></div>').insertAfter(input);

    function syncSuggestionBoxWidth() {
      box.css("width", input.outerWidth());
    }

    // Funcion debounce: reduce llamadas AJAX mientras el usuario escribe.
    function debounce(callback, wait) {
      let timerId;
      return (...args) => {
        clearTimeout(timerId);
        timerId = setTimeout(() => {
          callback(...args);
        }, wait);
      };
    }

    // Busca sugerencias por nombre de producto.
    function buscarProductos() {
      const term = input.val().trim();
      if (term.length < 2) {
        box.hide();
        return;
      }

      $.getJSON(smartSearch.ajaxurl, {
        action: "smart_search_suggest",
        term,
        nonce: smartSearch.nonce,
      }, function (data) {
        box.empty();
        if (!data.length) {
          box.hide();
          return;
        }

        data.forEach((item) => {
          const el = $("<div></div>")
            .text(item.title)
            .addClass("wssb-suggest-item")
            .click(() => { window.location.href = item.url; });
          box.append(el);
        });
        syncSuggestionBoxWidth();
        box.show();
      });
    }

    syncSuggestionBoxWidth();
    $(window).on("resize", syncSuggestionBoxWidth);

    // Mantiene proteccion contra exceso de consultas con menor latencia percibida.
    input.on("keyup", debounce(buscarProductos, 200));

    // Ocultar cuando clic fuera.
    $(document).on("click", (e) => {
      if (!$(e.target).closest("#wssb-suggest-box, .search-field").length) {
        box.hide();
      }
    });
  });
})(jQuery);
