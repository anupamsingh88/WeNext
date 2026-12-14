(() => {
  const topbar = document.querySelector(".topbar");
  const inner = topbar ? topbar.querySelector(".topbar-inner") : null;
  const nav = inner ? inner.querySelector(".top-nav, .nav-links") : null;
  if (!topbar || !inner || !nav) return;

  if (!inner.querySelector(".adm-menu-toggle")) {
    const btn = document.createElement("button");
    btn.type = "button";
    btn.className = "adm-menu-toggle";
    btn.setAttribute("aria-expanded", "false");
    btn.setAttribute("aria-label", "Toggle admin menu");
    btn.innerHTML =
      '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 7h16M4 12h16M4 17h16"/></svg><span>Menu</span>';

    const topRight = inner.querySelector(".top-right");
    if (topRight) {
      inner.insertBefore(btn, topRight);
    } else {
      inner.appendChild(btn);
    }

    const setOpen = (open) => {
      topbar.classList.toggle("is-nav-open", open);
      btn.setAttribute("aria-expanded", String(open));
      const label = btn.querySelector("span");
      if (label) label.textContent = open ? "Close" : "Menu";
    };

    btn.addEventListener("click", () => {
      setOpen(!topbar.classList.contains("is-nav-open"));
    });

    nav.querySelectorAll("a").forEach((a) => {
      a.addEventListener("click", () => {
        if (window.innerWidth <= 920) setOpen(false);
      });
    });

    window.addEventListener("resize", () => {
      if (window.innerWidth > 920) setOpen(false);
    });
  }
})();
