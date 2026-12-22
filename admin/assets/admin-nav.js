(() => {
  const sidebar = document.getElementById("admSidebar");
  if (!sidebar) return;

  const drawerMode = window.matchMedia("(max-width: 920px), (hover: none)");
  const menu = document.getElementById("admSidebarToggle");
  const close = document.getElementById("admSidebarClose");
  const backdrop = document.getElementById("admSidebarBackdrop");
  const topbar = document.querySelector(".adm-mobile-bar");
  const main = document.querySelector(".adm-main");
  const firstLink = sidebar.querySelector(".adm-sb-brand");
  const lastLink = sidebar.querySelector(".adm-sb-logout");
  const students = document.getElementById("admStudentsToggle");
  const studentItem = students.closest(".adm-sb-item");
  const views = document.getElementById("admStudentsTree");
  let hoverTimer;

  function setStudentsOpen(open) {
    clearTimeout(hoverTimer);
    students.setAttribute("aria-expanded", String(open));
    views.inert = !open;
  }

  function setDrawerOpen(open) {
    document.body.classList.toggle("is-sidebar-open", open);
    menu.setAttribute("aria-expanded", String(open));
    sidebar.inert = drawerMode.matches && !open;
    topbar.inert = open;
    main.inert = open;

    if (open) {
      sidebar.setAttribute("role", "dialog");
      sidebar.setAttribute("aria-modal", "true");
      close.focus();
    } else {
      sidebar.removeAttribute("role");
      sidebar.removeAttribute("aria-modal");
      if (drawerMode.matches) menu.focus({ preventScroll: true });
    }
  }

  function syncLayout() {
    if (document.body.classList.contains("is-sidebar-open")) setDrawerOpen(false);
    sidebar.inert = drawerMode.matches;
    setStudentsOpen(drawerMode.matches && !!views.querySelector("[aria-current]"));
  }

  menu.addEventListener("click", () => setDrawerOpen(true));
  close.addEventListener("click", () => setDrawerOpen(false));
  backdrop.addEventListener("click", () => setDrawerOpen(false));
  sidebar.addEventListener("click", (event) => {
    if (drawerMode.matches && event.target.closest("a")) setDrawerOpen(false);
  });

  // Ignore quick crossings. Keep the list in place while moving to a lower link.
  studentItem.addEventListener("pointerenter", (event) => {
    if (drawerMode.matches || event.pointerType === "touch" || !views.inert) return;
    hoverTimer = setTimeout(() => setStudentsOpen(true), 100);
  });
  studentItem.addEventListener("pointerleave", () => clearTimeout(hoverTimer));
  students.addEventListener("click", () => setStudentsOpen(views.inert));
  sidebar.addEventListener("keydown", (event) => {
    if (drawerMode.matches && event.key === "Tab") {
      const boundary = event.shiftKey ? firstLink : lastLink;
      if (event.target === boundary) {
        event.preventDefault();
        (event.shiftKey ? lastLink : firstLink).focus();
      }
      return;
    }
  });
  document.addEventListener("keydown", (event) => {
    if (event.key !== "Escape" || event.defaultPrevented) return;
    if (drawerMode.matches && !sidebar.inert) {
      setDrawerOpen(false);
    } else if (!drawerMode.matches && (sidebar.matches(":hover") || sidebar.contains(event.target))) {
      const focusInTree = views.contains(event.target);
      setStudentsOpen(false);
      if (focusInTree) students.focus();
    }
  });

  // Start each desktop reveal with the same icon positions, even on Students.
  sidebar.addEventListener("pointerleave", () => {
    if (!drawerMode.matches && !sidebar.querySelector(":focus-visible")) setStudentsOpen(false);
  });
  sidebar.addEventListener("focusout", (event) => {
    if (!drawerMode.matches && !sidebar.contains(event.relatedTarget) && !sidebar.matches(":hover")) {
      setStudentsOpen(false);
    }
  });

  drawerMode.addEventListener("change", syncLayout);
  syncLayout();
})();
