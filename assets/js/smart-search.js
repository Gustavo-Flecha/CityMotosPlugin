(function ($) {
  $(document).ready(function () {
    const input = $(".search-field");
    const box = $('<div id="wssb-suggest-box"></div>').css({
      position: "absolute",
      background: "#fff",
      border: "1px solid #ccc",
      borderRadius: "4px",
      zIndex: 9999,
      display: "none",
      maxHeight: "250px",
      overflowY: "auto",
      width: input.outerWidth(),
    }).insertAfter(input);

    // ✅ Función debounce (evita llamadas excesivas)
    function debounce(callback, wait) {
      let timerId;
      console.log('✅ Debounce activado con espera de', wait, 'ms');
      return (...args) => {
        clearTimeout(timerId);
        timerId = setTimeout(() => {
          callback(...args);
        }, wait);
      };
    }

    // ✅ Función principal de búsqueda
    function buscarProductos() {
      const term = input.val().trim();
      if (term.length < 2) {
        box.hide();
        return;
      }

      $.getJSON("/wp-admin/admin-ajax.php", { action: "smart_search_suggest", term }, function (data) {
        box.empty();
        if (!data.length) {
          box.hide();
          return;
        }

        data.forEach((item) => {
          const el = $("<div></div>")
            .text(item.title)
            .css({ padding: "6px 10px", cursor: "pointer" })
            .hover(
              function () { $(this).css("background", "#eee"); },
              function () { $(this).css("background", "#fff"); }
            )
            .click(() => { window.location.href = item.url; });
          box.append(el);
        });
        box.show();
      });
    }

    // ✅ Usamos debounce al tipear
    input.on("keyup", debounce(buscarProductos, 6000));

    // ✅ Ocultar cuando clic fuera
    $(document).on("click", (e) => {
      if (!$(e.target).closest("#wssb-suggest-box, .search-field").length) {
        box.hide();
      }
    });
  });
})(jQuery);
