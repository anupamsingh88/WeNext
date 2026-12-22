/* ===== WeNext Interactive Frontend Engine (Lenis + GSAP + Canvas + Simulator) ===== */
(function () {
  document.documentElement.classList.add("js");
  var motionPreference = window.matchMedia("(prefers-reduced-motion: reduce)");
  var reduce = motionPreference.matches;
  var hasGsap = typeof window.gsap !== "undefined" && typeof window.ScrollTrigger !== "undefined";
  var hasLenis = typeof window.Lenis !== "undefined";

  if (!hasGsap) {
    document.documentElement.classList.add("no-gsap");
  }

  // Touch browsers can defer :active until the tap is already over.
  document.querySelectorAll(".btn").forEach(function (button) {
    button.addEventListener("pointerdown", function (event) {
      if (event.pointerType !== "touch" || !event.isPrimary || button.disabled ||
          motionPreference.matches || !button.animate) return;
      button.animate([
        { transform: "scale(1)" },
        { transform: "scale(.965)", offset: .32 },
        { transform: "scale(1)" }
      ], { duration: 260, easing: "ease-out" });
    }, { passive: true });
  });

  var nav = document.getElementById("nav"),
    btn = document.getElementById("menuButton");

  var homeMasthead = document.getElementById("homeMasthead");

  var lastNavH = null;
  function syncNavH() {
    if (!nav || nav.classList.contains("open")) return;
    var headerHeight = homeMasthead ? homeMasthead.offsetHeight : nav.offsetHeight + 24;
    if (headerHeight === lastNavH) return;
    lastNavH = headerHeight;
    document.documentElement.style.setProperty("--nav-h", headerHeight + "px");
  }

  function setOpen(open) {
    if (!nav || !btn) return;
    nav.classList.toggle("open", open);
    btn.setAttribute("aria-expanded", String(open));
    btn.textContent = open ? "Close \u2715" : "Menu";
    syncNavH();
  }

  if (btn) {
    btn.addEventListener("click", function () {
      setOpen(!nav.classList.contains("open"));
    });
  }

  /* ----- Nav Dropdowns (About + Portals) ----- */
  var navDropdowns = Array.prototype.slice.call(document.querySelectorAll("[data-nav-dd]"));
  function closeAllDropdowns(except) {
    navDropdowns.forEach(function (dd) {
      if (dd === except) return;
      dd.classList.remove("is-open");
      var trig = dd.querySelector(".nav-dd-trigger");
      if (trig) trig.setAttribute("aria-expanded", "false");
    });
  }
  navDropdowns.forEach(function (dd) {
    var trig = dd.querySelector(".nav-dd-trigger");
    if (!trig) return;
    trig.addEventListener("click", function (e) {
      var isButton = trig.tagName === "BUTTON";
      var isMobileNav = window.innerWidth <= 960;
      if (isButton || isMobileNav) {
        e.preventDefault();
        e.stopPropagation();
        var willOpen = !dd.classList.contains("is-open");
        closeAllDropdowns(dd);
        dd.classList.toggle("is-open", willOpen);
        trig.setAttribute("aria-expanded", String(willOpen));
      } else {
        closeAllDropdowns();
      }
    });
  });

  document.querySelectorAll("#navRight a").forEach(function (a) {
    a.addEventListener("click", function () {
      if (a.classList.contains("nav-dd-trigger") && window.innerWidth <= 960) return;
      closeAllDropdowns();
      setOpen(false);
    });
  });

  window.addEventListener("resize", function () {
    if (window.innerWidth > 960) setOpen(false);
    closeAllDropdowns();
    syncNavH();
  });
  if (homeMasthead) {
    if ("ResizeObserver" in window) {
      new ResizeObserver(syncNavH).observe(homeMasthead);
    }
    document.addEventListener("keydown", function (event) {
      if (event.key === "Escape") {
        closeAllDropdowns();
        if (nav.classList.contains("open")) {
          setOpen(false);
          btn.focus();
        }
      }
    });
    document.addEventListener("click", function (event) {
      if (!event.target.closest("[data-nav-dd]")) {
        closeAllDropdowns();
      }
      if (nav.classList.contains("open") && !nav.contains(event.target)) setOpen(false);
    });
  }

  window.addEventListener("load", syncNavH);
  syncNavH();

  /* ----- Lenis Smooth Scroll + GSAP Ticker Sync ----- */
  var lenis = null;
  if (hasLenis && !reduce) {
    lenis = new window.Lenis({
      lerp: 0.22,
      smoothWheel: true,
      wheelMultiplier: 1.05,
      touchMultiplier: 1.25
    });

    if (hasGsap) {
      window.gsap.registerPlugin(window.ScrollTrigger);
      lenis.on("scroll", window.ScrollTrigger.update);
      window.gsap.ticker.add(function (time) {
        lenis.raf(time * 1000);
      });
      window.gsap.ticker.lagSmoothing(0);
    } else {
      function lenisRaf(time) {
        lenis.raf(time);
        requestAnimationFrame(lenisRaf);
      }
      requestAnimationFrame(lenisRaf);
    }
  } else if (hasGsap) {
    window.gsap.registerPlugin(window.ScrollTrigger);
  }

  /* Clean Sober Hero: Particle canvas intentionally omitted */

  /* ----- Hero Flip Words (Pauses automatically when scrolled off-screen) ----- */
  var flipEl = document.getElementById("heroFlipWord");
  var heroInView = true;
  if (flipEl && !reduce) {
    if ("IntersectionObserver" in window) {
      var heroEl = document.getElementById("home");
      if (heroEl) {
        var heroIo = new IntersectionObserver(function (entries) {
          heroInView = entries[0] ? entries[0].isIntersecting : true;
        }, { threshold: 0.02 });
        heroIo.observe(heroEl);
      }
    }
    var words = [];
    try {
      words = JSON.parse(flipEl.getAttribute("data-words") || "[]");
    } catch (_) {
      words = [];
    }
    if (words.length > 1) {
      var wordIndex = 0;
      setInterval(function () {
        if (!heroInView || document.hidden) return;
        flipEl.classList.add("is-out");
        setTimeout(function () {
          wordIndex = (wordIndex + 1) % words.length;
          flipEl.textContent = words[wordIndex];
          flipEl.classList.remove("is-out");
          flipEl.classList.add("is-in");
          requestAnimationFrame(function () {
            requestAnimationFrame(function () {
              flipEl.classList.remove("is-in");
            });
          });
        }, 320);
      }, 3200);
    }
  }

  /* ----- Interactive Auto-Cycling 3-Mode Hero Studio Simulator ----- */
  var simCard = document.getElementById("simCard");
  var simTabs = Array.prototype.slice.call(document.querySelectorAll(".sim-tab"));
  var simPanes = Array.prototype.slice.call(document.querySelectorAll(".sim-pane"));
  var simProgressBar = document.getElementById("simProgressBar");
  var simAutoStatus = document.getElementById("simAutoStatus");

  var simOrder = ["code", "design", "office"];
  var simIndex = 0;
  var simPaused = false;
  var simDuration = 6800;
  var simElapsed = 0;
  var sceneTimers = [];

  function clearSceneTimers() {
    sceneTimers.forEach(function (id) { clearTimeout(id); });
    sceneTimers = [];
  }

  function queueScene(fn, delay) {
    if (reduce) {
      fn();
      return;
    }
    sceneTimers.push(setTimeout(fn, delay));
  }

  function applyDesignSwatch(accent) {
    var poster = document.getElementById("simPoster");
    var swatches = Array.prototype.slice.call(document.querySelectorAll("[data-poster-accent]"));
    if (poster) poster.setAttribute("data-accent", accent);
    swatches.forEach(function (btn) {
      btn.classList.toggle("is-active", btn.getAttribute("data-poster-accent") === accent);
    });
  }

  function runCodeScene() {
    var codeLines = Array.prototype.slice.call(document.querySelectorAll("#simCodeTarget .sim-line[data-build-step]"));
    var siteParts = Array.prototype.slice.call(document.querySelectorAll("#simBuiltSite [data-site-part]"));
    var builtSite = document.getElementById("simBuiltSite");
    var liveState = document.getElementById("mbLiveState");
    var codeBadge = document.getElementById("simCodeBadge");
    var termLine = document.getElementById("simTerminalLine");

    codeLines.forEach(function (el) { el.classList.remove("is-shown"); });
    siteParts.forEach(function (el) { el.classList.remove("is-built"); });
    if (builtSite) builtSite.classList.remove("is-built");
    if (liveState) liveState.textContent = "Building";
    if (codeBadge) {
      codeBadge.textContent = "Writing Code...";
      codeBadge.classList.remove("is-ready", "is-alert");
    }
    if (termLine) termLine.textContent = "initializing landing.php...";

    if (codeLines[0]) codeLines[0].classList.add("is-shown");
    if (siteParts[0]) siteParts[0].classList.add("is-built");
    if (termLine) termLine.textContent = "rendered <nav> header component";

    queueScene(function () {
      if (codeLines[1]) codeLines[1].classList.add("is-shown");
      if (siteParts[1]) siteParts[1].classList.add("is-built");
      if (termLine) termLine.textContent = "compiled Hero Banner + Prussian/Beige tokens";
    }, 1050);

    queueScene(function () {
      if (codeLines[2]) codeLines[2].classList.add("is-shown");
      if (siteParts[2]) siteParts[2].classList.add("is-built");
      if (termLine) termLine.textContent = "wired Coral CTA & live project metrics";
    }, 2200);

    queueScene(function () {
      if (codeLines[3]) codeLines[3].classList.add("is-shown");
      if (builtSite) builtSite.classList.add("is-built");
      if (liveState) liveState.textContent = "Live";
      if (codeBadge) {
        codeBadge.textContent = "Website Built";
        codeBadge.classList.add("is-ready");
      }
      if (termLine) termLine.textContent = "deployed: wenext.app/student (100% live)";
    }, 3450);
  }

  function runDesignScene() {
    var poster = document.getElementById("simPoster");
    var tools = Array.prototype.slice.call(document.querySelectorAll(".design-toolbar .dt-tool"));
    var cursor = document.getElementById("designCursor");
    var badge = document.getElementById("simDesignBadge");
    var stepLabel = document.getElementById("designStepLabel");
    var exportChip = document.getElementById("designExportChip");

    function setTool(name) {
      tools.forEach(function (t) {
        t.classList.toggle("is-active", t.getAttribute("data-tool") === name);
      });
    }

    if (poster) poster.classList.remove("has-vector", "is-snapping");
    if (cursor) cursor.style.transform = "translate(18px, 14px)";
    if (badge) {
      badge.textContent = "Drawing Vector...";
      badge.classList.remove("is-ready", "is-alert");
    }
    if (stepLabel) stepLabel.textContent = "Plotting Bezier Anchor";
    if (exportChip) exportChip.textContent = "Drafting Layers...";
    applyDesignSwatch("coral");
    setTool("pen");

    queueScene(function () {
      if (poster) poster.classList.add("has-vector");
      if (cursor) cursor.style.transform = "translate(112px, 34px)";
      if (stepLabel) stepLabel.textContent = "Vector Arc Fitted";
    }, 220);

    queueScene(function () {
      setTool("type");
      if (poster) poster.classList.add("is-snapping");
      if (cursor) cursor.style.transform = "translate(96px, 118px)";
      if (badge) badge.textContent = "Aligning Grid...";
      if (stepLabel) stepLabel.textContent = "Snap Center 540px";
    }, 1550);

    queueScene(function () {
      setTool("palette");
      applyDesignSwatch("ocean");
      if (cursor) cursor.style.transform = "translate(148px, 84px)";
      if (stepLabel) stepLabel.textContent = "Columbia Blue Palette Active";
    }, 2900);

    queueScene(function () {
      setTool("move");
      if (poster) poster.classList.remove("is-snapping");
      applyDesignSwatch("coral");
      if (cursor) cursor.style.transform = "translate(42px, 126px)";
      if (badge) {
        badge.textContent = "Poster Ready";
        badge.classList.add("is-ready");
      }
      if (stepLabel) stepLabel.textContent = "Brand Kit Complete";
      if (exportChip) exportChip.textContent = "Export: Brand_Deck.svg";
    }, 4200);
  }

  function runOfficeScene() {
    var rows = Array.prototype.slice.call(document.querySelectorAll("#simExcelGrid .xl-row"));
    var errRow = document.getElementById("xlErrorRow");
    var fixCell = document.getElementById("xlFixCell");
    var totalCell = document.getElementById("xlTotalCell");
    var formulaBar = document.querySelector(".sim-formula-bar");
    var formulaText = document.getElementById("simFormulaText");
    var badge = document.getElementById("simOfficeBadge");
    var statusDot = document.getElementById("xlStatusDot");
    var statusLine = document.getElementById("xlStatusLine");

    rows.forEach(function (r, idx) {
      r.classList.toggle("is-entered", idx === 0);
      r.classList.remove("is-active");
    });
    if (fixCell) {
      fixCell.textContent = "#REF!";
      fixCell.classList.add("is-error");
      fixCell.classList.remove("is-fixed");
    }
    if (totalCell) {
      totalCell.textContent = "#VALUE!";
      totalCell.classList.remove("is-fixed");
    }
    if (formulaBar) formulaBar.classList.remove("is-fixing", "is-ok");
    if (badge) {
      badge.textContent = "Entering Records...";
      badge.classList.remove("is-ready", "is-alert");
    }
    if (formulaText) formulaText.textContent = "Row 101 verified: Aarav S. (42,500)";
    if (statusDot) statusDot.textContent = ">";
    if (statusLine) statusLine.textContent = "Operator entering batch placement rows...";

    queueScene(function () {
      if (rows[1]) rows[1].classList.add("is-entered", "is-active");
      if (formulaText) formulaText.textContent = "Adding Row 102: Priya K. -> MIS Ops";
      if (statusLine) statusLine.textContent = "Row 102 added; running VLOOKUP check...";
    }, 220);

    queueScene(function () {
      if (rows[1]) rows[1].classList.remove("is-active");
      if (rows[2]) rows[2].classList.add("is-entered", "is-active");
      if (formulaText) formulaText.textContent = "Adding Row 103: Rohan M. -> 38,900";
      if (statusLine) statusLine.textContent = "Row 103 synced; auditing SUM formula...";
    }, 1300);

    queueScene(function () {
      if (rows[2]) rows[2].classList.remove("is-active");
      if (rows[3]) rows[3].classList.add("is-entered");
      if (errRow) errRow.classList.add("is-active");
      if (formulaBar) formulaBar.classList.add("is-fixing");
      if (badge) {
        badge.textContent = "2 Excel Errors";
        badge.classList.add("is-alert");
      }
      if (formulaText) formulaText.textContent = "ISSUE D3: Broken VLOOKUP (#REF!)";
      if (statusDot) statusDot.textContent = "!";
      if (statusLine) statusLine.textContent = "Fixing #REF! in D3 & recalculating D5...";
    }, 2350);

    queueScene(function () {
      if (formulaText) formulaText.textContent = "=IFERROR(VLOOKUP(B3,Sheet2!A:D,4,0),46200)";
      if (statusLine) statusLine.textContent = "Repairing lookup range + formatting currency...";
    }, 3450);

    queueScene(function () {
      if (errRow) errRow.classList.remove("is-active");
      if (rows[3]) rows[3].classList.add("is-active");
      if (fixCell) {
        fixCell.textContent = "46,200";
        fixCell.classList.remove("is-error");
        fixCell.classList.add("is-fixed");
      }
      if (totalCell) {
        totalCell.textContent = "1,27,600";
        totalCell.classList.add("is-fixed");
      }
      if (formulaBar) {
        formulaBar.classList.remove("is-fixing");
        formulaBar.classList.add("is-ok");
      }
      if (badge) {
        badge.textContent = "0 Errors · Fixed";
        badge.classList.remove("is-alert");
        badge.classList.add("is-ready");
      }
      if (statusDot) statusDot.textContent = "\u2713";
      if (statusLine) statusLine.textContent = "Sheet reconciled: #REF! & #VALUE! resolved";
    }, 4550);
  }

  /* ----- Smooth Auto-Cycle Switch with Composed Pane Crossfade ----- */
  function activateSimMode(mode) {
    clearSceneTimers();
    simElapsed = 0;
    if (simProgressBar) {
      simProgressBar.style.transition = "none";
      simProgressBar.style.transform = "scaleX(0)";
      void simProgressBar.offsetWidth;
      simProgressBar.style.transition = "";
    }
    simIndex = Math.max(0, simOrder.indexOf(mode));

    if (mode === "code") runCodeScene();
    else if (mode === "design") runDesignScene();
    else if (mode === "office") runOfficeScene();

    requestAnimationFrame(function () {
      simTabs.forEach(function (t) {
        var on = t.getAttribute("data-sim") === mode;
        t.classList.toggle("is-active", on);
        t.setAttribute("aria-selected", String(on));
      });
      simPanes.forEach(function (p) {
        p.classList.toggle("is-active", p.getAttribute("data-sim-pane") === mode);
      });
    });
  }

  simTabs.forEach(function (tab) {
    tab.addEventListener("click", function () {
      activateSimMode(tab.getAttribute("data-sim") || "code");
    });
  });

  // Interactive Design Swatches in Simulator Design Pane
  var swatchBtns = Array.prototype.slice.call(document.querySelectorAll("[data-poster-accent]"));
  swatchBtns.forEach(function (b) {
    b.addEventListener("click", function () {
      applyDesignSwatch(b.getAttribute("data-poster-accent") || "coral");
    });
  });

  // Kick off Scene 1 immediately
  if (simTabs.length) {
    activateSimMode("code");
  }

  // Smooth auto-cycle loop (pauses neatly while hovered)
  if (simTabs.length && !reduce) {
    if (simCard) {
      simCard.addEventListener("pointerenter", function (event) {
        if (event.pointerType !== "mouse") return;
        simPaused = true;
        if (simAutoStatus) {
          simAutoStatus.classList.add("is-paused");
          simAutoStatus.lastChild.textContent = "Paused";
        }
      });
      simCard.addEventListener("pointerleave", function (event) {
        if (event.pointerType !== "mouse") return;
        simPaused = false;
        if (simAutoStatus) {
          simAutoStatus.classList.remove("is-paused");
          simAutoStatus.lastChild.textContent = "Auto Demo";
        }
      });
    }

    var simTickMs = 100;
    setInterval(function () {
      if (simPaused || !heroInView || document.hidden) return;
      simElapsed += simTickMs;
      if (simProgressBar) {
        simProgressBar.style.transform = "scaleX(" + Math.min(1, simElapsed / simDuration).toFixed(3) + ")";
      }
      if (simElapsed >= simDuration) {
        simIndex = (simIndex + 1) % simOrder.length;
        activateSimMode(simOrder[simIndex]);
      }
    }, simTickMs);
  }

  /* ----- Interactive Feature Strip Auto-Spotlight & Cursor Tracking ----- */
  var featStrip = document.getElementById("featStrip");
  var featItems = Array.prototype.slice.call(document.querySelectorAll("#featStrip .fi"));
  if (featItems.length) {
    var featIdx = 0;
    var featPaused = false;

    function setLiveFeature(index) {
      featIdx = index;
      featItems.forEach(function (item, idx) {
        item.classList.toggle("is-live", idx === index);
      });
    }

    featItems.forEach(function (item, idx) {
      var card = item.querySelector(".fi-card");
      item.addEventListener("pointerenter", function () {
        featPaused = true;
        setLiveFeature(idx);
      });
      if (card) {
        card.addEventListener("pointermove", function (e) {
          var rect = card.getBoundingClientRect();
          card.style.setProperty("--fx", (e.clientX - rect.left).toFixed(1) + "px");
          card.style.setProperty("--fy", (e.clientY - rect.top).toFixed(1) + "px");
        });
      }
    });

    if (featStrip) {
      featStrip.addEventListener("pointerleave", function () {
        featPaused = false;
      });
    }

    if (!reduce) {
      setInterval(function () {
        if (featPaused || document.hidden) return;
        setLiveFeature((featIdx + 1) % featItems.length);
      }, 2400);
    }
  }

  /* ----- Interactive Learning Pipeline Pills & Commitment Cycle in About Bento ----- */
  var pipeCard = document.getElementById("aboutPipeCard");
  var pipeBtns = Array.prototype.slice.call(document.querySelectorAll(".pipe-pill"));
  var pipeOutput = document.getElementById("pipeOutput");
  var pipeArt = pipeCard && pipeCard.querySelector(".pipe-art");
  var pipeProgress = document.getElementById("pipeProgress");
  var pipeDeliverable = document.getElementById("pipeDeliverable");

  if (pipeBtns.length) {
    var pipeIdx = 0;
    var pipePaused = false;

    function selectPipe(index) {
      pipeIdx = index;
      var activeBtn = pipeBtns[index];
      if (!activeBtn) return;
      pipeBtns.forEach(function (x, i) { x.classList.toggle("is-active", i === index); });
      if (pipeArt) pipeArt.dataset.stage = activeBtn.dataset.pipeIdx;
      if (pipeOutput) pipeOutput.textContent = activeBtn.getAttribute("data-pipe") || "";
      if (pipeDeliverable) pipeDeliverable.textContent = activeBtn.getAttribute("data-deliverable") || "";
      if (pipeProgress) pipeProgress.style.width = (((index + 1) / pipeBtns.length) * 100).toFixed(1) + "%";
    }

    pipeBtns.forEach(function (b, i) {
      b.addEventListener("click", function () {
        selectPipe(i);
      });
    });

    if (pipeCard) {
      pipeCard.addEventListener("pointerenter", function () { pipePaused = true; });
      pipeCard.addEventListener("pointerleave", function () { pipePaused = false; });
    }

    if (!reduce) {
      setInterval(function () {
        if (pipePaused || document.hidden || motionPreference.matches || (pipeCard && pipeCard.matches(":focus-within"))) return;
        selectPipe((pipeIdx + 1) % pipeBtns.length);
      }, 4500);
    }
  }

  var commitCard = document.getElementById("aboutCommitCard");
  var commitRows = Array.prototype.slice.call(document.querySelectorAll("#commitList li"));
  if (commitRows.length && !reduce) {
    var cIdx = 0;
    var cPaused = false;
    if (commitCard) {
      commitCard.addEventListener("pointerenter", function () { cPaused = true; });
      commitCard.addEventListener("pointerleave", function () { cPaused = false; });
    }
    commitRows.forEach(function (li, i) {
      li.addEventListener("pointerenter", function () {
        cIdx = i;
        commitRows.forEach(function (row, j) { row.classList.toggle("is-focused", j === i); });
      });
    });
    setInterval(function () {
      if (cPaused || document.hidden) return;
      cIdx = (cIdx + 1) % commitRows.length;
      commitRows.forEach(function (row, j) { row.classList.toggle("is-focused", j === cIdx); });
    }, 2200);
  }

  /* ----- Studio Bento: Auto-Rotating Quote Card & Interactive Day Schedule ----- */
  var sbQuoteCard = document.getElementById("sbQuoteCard");
  var sbQuoteText = document.getElementById("sbQuoteText");
  var sbQuoteDots = Array.prototype.slice.call(document.querySelectorAll("#sbQuoteDots span"));
  var sbQuotes = [
    "&ldquo;A brighter <em>you</em>, a bolder tomorrow.&rdquo;",
    "&ldquo;Learn by <em>building</em>, ship real work.&rdquo;",
    "&ldquo;Every <em>project</em> unlocks confidence.&rdquo;"
  ];
  var sbQuotesFromDb = false;
  if (sbQuoteCard && sbQuoteCard.getAttribute("data-quotes")) {
    try {
      var parsedQuotes = JSON.parse(sbQuoteCard.getAttribute("data-quotes") || "[]");
      if (Array.isArray(parsedQuotes) && parsedQuotes.length) {
        sbQuotes = parsedQuotes;
        sbQuotesFromDb = true;
      }
    } catch (_) {}
  }
  var sbQIdx = 0;
  function showQuote(idx) {
    sbQIdx = (idx + sbQuotes.length) % sbQuotes.length;
    if (sbQuoteText) {
      if (sbQuotesFromDb) {
        sbQuoteText.textContent = "\u201C" + sbQuotes[sbQIdx] + "\u201D";
      } else {
        sbQuoteText.innerHTML = sbQuotes[sbQIdx];
      }
    }
    sbQuoteDots.forEach(function (d, i) { d.classList.toggle("is-on", i === sbQIdx); });
  }
  if (sbQuoteCard) {
    if (sbQuotesFromDb) showQuote(0);
    sbQuoteCard.addEventListener("click", function () { showQuote(sbQIdx + 1); });
    if (!reduce) {
      setInterval(function () {
        if (!document.hidden) showQuote(sbQIdx + 1);
      }, 4200);
    }
  }

  var sbDayTitle = document.getElementById("sbDayTitle");
  var sbTodayBadge = document.getElementById("sbTodayBadge");
  var sbPrevDay = document.getElementById("sbPrevDay");
  var sbNextDay = document.getElementById("sbNextDay");
  var sbEv1 = document.getElementById("sbEv1");
  var sbEv2 = document.getElementById("sbEv2");
  var sbEv3 = document.getElementById("sbEv3");
  var sbEv4 = document.getElementById("sbEv4");
  var sbDays = [
    {
      title: "Mon, Batch 2026",
      badge: "Today",
      e1: ["Full Stack Lab", "10:00 AM \u2013 12:30 PM", "1 / 4"],
      e2: ["Mentor Review", "4:00 PM \u2013 5:30 PM", "4 / 6"],
      e3: ["Design Critique", "1:00 PM \u2013 2:30 PM", "3 / 5"],
      e4: ["Live Project Sprint", "11:30 AM \u2013 5:30 PM", "2 / 6"]
    },
    {
      title: "Wed, Build Day",
      badge: "Midweek",
      e1: ["PHP & MySQL CRUD", "10:00 AM \u2013 12:00 PM", "1 / 3"],
      e2: ["Portfolio Audit", "4:30 PM \u2013 6:00 PM", "4 / 6"],
      e3: ["Brand Vector UI", "12:30 PM \u2013 3:00 PM", "2 / 5"],
      e4: ["Excel Formula Clinic", "1:30 PM \u2013 5:00 PM", "3 / 6"]
    },
    {
      title: "Fri, Demo Day",
      badge: "Showcase",
      e1: ["GitHub Ship & Deploy", "10:00 AM \u2013 1:00 PM", "1 / 4"],
      e2: ["Hiring Prep", "4:00 PM \u2013 6:00 PM", "4 / 6"],
      e3: ["MIS Case Evaluation", "1:30 PM \u2013 3:00 PM", "3 / 5"],
      e4: ["1-on-1 Live Showcase", "11:00 AM \u2013 5:30 PM", "2 / 6"]
    }
  ];
  var schedDataEl = document.getElementById("wnStudioScheduleData");
  if (schedDataEl) {
    try {
      var parsedSched = JSON.parse(schedDataEl.textContent || "[]");
      if (Array.isArray(parsedSched) && parsedSched.length) {
        sbDays = parsedSched;
      }
    } catch (_) {}
  }
  var sbDayIdx = 0;
  function renderStudioDay(idx) {
    sbDayIdx = (idx + sbDays.length) % sbDays.length;
    var d = sbDays[sbDayIdx];
    if (sbDayTitle) sbDayTitle.textContent = d.title || "";
    if (sbTodayBadge && d.badge) sbTodayBadge.textContent = d.badge;
    function applyEv(el, spec) {
      if (!el || !spec) return;
      var b = el.querySelector("b"), s = el.querySelector("small");
      if (b) b.textContent = spec[0];
      if (s) s.textContent = spec[1];
      el.style.gridColumn = spec[2];
    }
    applyEv(sbEv1, d.e1);
    applyEv(sbEv2, d.e2);
    applyEv(sbEv3, d.e3);
    applyEv(sbEv4, d.e4);
  }
  if (sbPrevDay) sbPrevDay.addEventListener("click", function () { renderStudioDay(sbDayIdx - 1); });
  if (sbNextDay) sbNextDay.addEventListener("click", function () { renderStudioDay(sbDayIdx + 1); });

  /* ----- Card Tilt Disabled on Outer Borders (Prevents Edge Hitbox Flicker) ----- */

  /* ----- Animated Metric Counters ----- */
  document.querySelectorAll("[data-count]").forEach(function (el) {
    var target = parseInt(el.getAttribute("data-count") || "0", 10);
    var suffix = el.getAttribute("data-suffix") || "";
    if (reduce || !target) {
      el.textContent = target + suffix;
      return;
    }
    var start = performance.now();
    function frame(now) {
      var p = Math.min(1, (now - start) / 1000);
      var eased = 1 - Math.pow(1 - p, 3);
      el.textContent = Math.round(eased * target) + suffix;
      if (p < 1) requestAnimationFrame(frame);
    }
    requestAnimationFrame(frame);
  });

  /* ----- Course Filter Tabs with Animated Sliding Glider ----- */
  var courseTabsWrap = document.querySelector(".course-tabs");
  var tabGlider = document.querySelector(".tab-glider");
  var courseTabs = Array.prototype.slice.call(document.querySelectorAll(".course-tab"));
  var courseCards = Array.prototype.slice.call(document.querySelectorAll("#course .cc[data-cat]"));

  function positionGlider(activeTab) {
    if (!tabGlider || !activeTab || !courseTabsWrap) return;
    tabGlider.style.width = activeTab.offsetWidth + "px";
    tabGlider.style.height = activeTab.offsetHeight + "px";
    tabGlider.style.transform =
      "translate3d(" + (activeTab.offsetLeft - 5) + "px, " + (activeTab.offsetTop - 5) + "px, 0)";
  }

  if (courseTabs.length) {
    positionGlider(document.querySelector(".course-tab.is-active"));
    window.addEventListener("resize", function () {
      positionGlider(document.querySelector(".course-tab.is-active"));
    });

    courseTabs.forEach(function (tab) {
      tab.addEventListener("click", function () {
        var filter = tab.getAttribute("data-filter") || "all";
        courseTabs.forEach(function (t) {
          var active = t === tab;
          t.classList.toggle("is-active", active);
          t.setAttribute("aria-selected", String(active));
        });
        positionGlider(tab);
        courseCards.forEach(function (card) {
          var match = filter === "all" || card.getAttribute("data-cat") === filter;
          card.classList.toggle("is-hidden", !match);
        });
        if (hasGsap && window.ScrollTrigger) {
          window.ScrollTrigger.refresh();
        }
        if (typeof refreshScrollMetrics === "function") {
          refreshScrollMetrics();
        }
      });
    });
  }

  /* ----- Interactive Slide-Over Syllabus Drawer ----- */
  var courseDataEl = document.getElementById("wnCourseData");
  var courseData = {};
  if (courseDataEl) {
    try {
      courseData = JSON.parse(courseDataEl.textContent || "{}");
    } catch (_) {
      courseData = {};
    }
  }

  var drawer = document.getElementById("syllabusDrawer");
  var backdrop = document.getElementById("syllabusBackdrop");
  var drawerCat = document.getElementById("drawerCat");
  var drawerTitle = document.getElementById("drawerTitle");
  var drawerBody = document.getElementById("drawerBody");
  var drawerFullLink = document.getElementById("drawerFullLink");
  var drawerEnrollBtn = document.getElementById("drawerEnrollBtn");
  var drawerClose = document.getElementById("drawerClose");

  function escapeHtml(str) {
    return String(str)
      .replace(/&/g, "&amp;")
      .replace(/</g, "&lt;")
      .replace(/>/g, "&gt;")
      .replace(/"/g, "&quot;");
  }

  function renderDrawerCourse(course, stackKey) {
    if (!course) return "";
    var stacks = course.stack_options && typeof course.stack_options === "object" ? course.stack_options : null;
    var activeStackKey = stacks ? (stacks[stackKey] ? stackKey : "php") : "";
    var activeStack = activeStackKey ? stacks[activeStackKey] : null;
    var weeksList = activeStack && Array.isArray(activeStack.weeks) ? activeStack.weeks : (Array.isArray(course.weeks) ? course.weeks : []);
    var descText = activeStack && activeStack.summary ? activeStack.summary : (course.description || "");

    var html = "";
    if (stacks) {
      html += '<div class="drawer-stack-box"><span class="drawer-stack-label">Choose Web Stack (PHP or MERN):</span><div class="drawer-course-tabs">';
      Object.keys(stacks).forEach(function (k) {
        var st = stacks[k];
        html += '<button type="button" class="drawer-course-tab' + (k === activeStackKey ? " is-active" : "") + '" data-drawer-stack="' + escapeHtml(k) + '">' + escapeHtml(st.label || k) + "</button>";
      });
      html += "</div></div>";
    }

    html += '<div class="drawer-course-meta"><p>' + escapeHtml(descText) + "</p>";
    html += '<span class="drawer-dur">Duration: ' + escapeHtml(course.duration || "3 months (12 weeks)") + "</span>";
    html += '<div class="drawer-tier-bar"><span><strong>Foundation Track</strong> Core Skills &amp; Starter Projects</span><span><strong>Pro Production Track</strong> System Design, Prompt Eng. &amp; LinkedIn/Resume</span></div></div>';
    if (weeksList.length > 0) {
      html += '<div class="drawer-weeks">';
      weeksList.forEach(function (w) {
        var isBonus = (w.level || "").toLowerCase() === "complimentary";
        html += '<div class="drawer-week' + (isBonus ? " is-bonus" : "") + '"><h4>' + escapeHtml(w.label || "") + "</h4><ul>";
        (w.topics || []).forEach(function (t) {
          html += "<li>" + escapeHtml(t) + "</li>";
        });
        html += "</ul>";
        if (w.task) {
          html += '<p class="drawer-week-task"><strong>Outcome:</strong> ' + escapeHtml(w.task) + "</p>";
        }
        html += "</div>";
      });
      html += "</div>";
    } else if (course.plan) {
      html += '<div class="drawer-plan-text">' + escapeHtml(course.plan) + "</div>";
    }
    return html;
  }

  function bindDrawerStackSwitcher(course, activeCatKey) {
    if (!drawerBody || !course || !course.stack_options) return;
    function syncDrawerStackButtons(sk) {
      var stObj = course.stack_options[sk];
      if (drawerEnrollBtn && stObj) {
        drawerEnrollBtn.setAttribute("data-enroll-stack", stObj.label || "");
      }
      if (drawerFullLink && stObj) {
        var baseUrl = course.slug
          ? "course-details?course=" + encodeURIComponent(course.slug)
          : "course-details?category=" + encodeURIComponent(activeCatKey || course.category || "technical");
        drawerFullLink.href = baseUrl + "&stack=" + encodeURIComponent(sk);
      }
      drawerBody.querySelectorAll("[data-drawer-stack]").forEach(function (btn) {
        btn.addEventListener("click", function () {
          var nextStack = btn.getAttribute("data-drawer-stack") || "php";
          var contentWrap = drawerBody.querySelector(".drawer-course-content");
          if (contentWrap) {
            contentWrap.innerHTML = renderDrawerCourse(course, nextStack);
          } else {
            drawerBody.innerHTML = renderDrawerCourse(course, nextStack);
          }
          drawerBody.scrollTop = 0;
          syncDrawerScrollBar();
          bindDrawerStackSwitcher(course, activeCatKey);
        });
      });
    }
    var activeBtn = drawerBody.querySelector("[data-drawer-stack].is-active");
    syncDrawerStackButtons(activeBtn ? activeBtn.getAttribute("data-drawer-stack") : "php");
  }

  function openSyllabusDrawer(catKey, courseId) {
    var byId = courseData && courseData._byId ? courseData._byId : null;
    var directCourse = courseId && byId ? byId[String(courseId)] : null;
    var cat = courseData[catKey];
    if (!drawer || !backdrop || (!cat && !directCourse)) return;

    if (drawerEnrollBtn) drawerEnrollBtn.removeAttribute("data-enroll-stack");

    if (directCourse) {
      var directCat = directCourse.category || catKey || "technical";
      if (drawerCat) drawerCat.textContent = directCourse.category_title || (cat && cat.title) || "Training Track";
      if (drawerFullLink) {
        drawerFullLink.href = directCourse.slug
          ? "course-details?course=" + encodeURIComponent(directCourse.slug)
          : "course-details?category=" + encodeURIComponent(directCat);
      }
      if (drawerTitle) drawerTitle.textContent = directCourse.title || "Course Syllabus";
      if (drawerEnrollBtn) drawerEnrollBtn.setAttribute("data-enroll-course", directCourse.title || "");
      if (drawerBody) {
        drawerBody.innerHTML = '<div class="drawer-course-content">' + renderDrawerCourse(directCourse, "php") + "</div>";
        drawerBody.scrollTop = 0;
        syncDrawerScrollBar();
        bindDrawerStackSwitcher(directCourse, directCat);
      }
    } else {
      if (drawerCat) drawerCat.textContent = cat.title || "Training Track";
      if (drawerFullLink) drawerFullLink.href = "course-details?category=" + encodeURIComponent(catKey);

      var courses = Array.isArray(cat.courses) ? cat.courses : [];
      if (courses.length === 0) {
        if (drawerTitle) drawerTitle.textContent = cat.title || "Curriculum";
        if (drawerBody) {
          drawerBody.innerHTML = '<div class="drawer-course-meta"><p>New courses in this track are currently being updated. Enroll to get early updates.</p></div>';
        }
        if (drawerEnrollBtn) drawerEnrollBtn.removeAttribute("data-enroll-course");
      } else {
        function drawSelected(idx, stackKey) {
          var selected = courses[idx];
          if (drawerTitle) drawerTitle.textContent = selected.title || cat.title;
          if (drawerEnrollBtn) {
            drawerEnrollBtn.setAttribute("data-enroll-course", selected.title || "");
            drawerEnrollBtn.removeAttribute("data-enroll-stack");
          }
          if (drawerFullLink) {
            drawerFullLink.href = selected.slug
              ? "course-details?course=" + encodeURIComponent(selected.slug)
              : "course-details?category=" + encodeURIComponent(catKey);
          }
          var tabsHtml = "";
          if (courses.length > 1) {
            tabsHtml += '<div class="drawer-course-tabs" data-course-switcher="1">';
            courses.forEach(function (c, i) {
              tabsHtml += '<button type="button" class="drawer-course-tab' + (i === idx ? " is-active" : "") + '" data-dc-idx="' + i + '">' + escapeHtml(c.title) + "</button>";
            });
            tabsHtml += "</div>";
          }
          if (drawerBody) {
            drawerBody.innerHTML = tabsHtml + '<div class="drawer-course-content">' + renderDrawerCourse(selected, stackKey || "php") + "</div>";
            drawerBody.scrollTop = 0;
            syncDrawerScrollBar();
            drawerBody.querySelectorAll("[data-dc-idx]").forEach(function (b) {
              b.addEventListener("click", function () {
                drawSelected(parseInt(b.getAttribute("data-dc-idx") || "0", 10), "php");
              });
            });
            bindDrawerStackSwitcher(selected, catKey);
          }
        }
        drawSelected(0, "php");
      }
    }

    backdrop.hidden = false;
    drawer.hidden = false;
    if (lenis) lenis.stop();
    if (drawerBody) {
      drawerBody.scrollTop = 0;
    }
    requestAnimationFrame(function () {
      backdrop.classList.add("is-open");
      drawer.classList.add("is-open");
      syncDrawerScrollBar();
    });
    if (drawerClose) drawerClose.focus();
  }

  var drawerScrollBar = document.getElementById("drawerScrollBar");
  function syncDrawerScrollBar() {
    if (!drawerBody || !drawerScrollBar) return;
    var maxScroll = drawerBody.scrollHeight - drawerBody.clientHeight;
    var pct = maxScroll > 0 ? Math.min(1, Math.max(0, drawerBody.scrollTop / maxScroll)) : 0;
    drawerScrollBar.style.transform = "scaleX(" + pct.toFixed(3) + ")";
  }
  if (drawerBody) {
    drawerBody.addEventListener("scroll", syncDrawerScrollBar, { passive: true });
    drawerBody.addEventListener("wheel", function (e) {
      e.stopPropagation();
    }, { passive: true });
    drawerBody.addEventListener("touchmove", function (e) {
      e.stopPropagation();
    }, { passive: true });
  }
  if (drawer) {
    drawer.addEventListener("wheel", function (e) {
      e.stopPropagation();
    }, { passive: true });
  }

  function closeSyllabusDrawer() {
    if (!drawer || !backdrop || drawer.hidden) return;
    backdrop.classList.remove("is-open");
    drawer.classList.remove("is-open");
    if (lenis) lenis.start();
    setTimeout(function () {
      backdrop.hidden = true;
      drawer.hidden = true;
    }, 320);
  }

  document.querySelectorAll("[data-syllabus-cat], [data-syllabus-course-id]").forEach(function (trigger) {
    trigger.addEventListener("click", function () {
      openSyllabusDrawer(
        trigger.getAttribute("data-syllabus-cat") || "",
        trigger.getAttribute("data-syllabus-course-id") || ""
      );
    });
  });
  if (drawerClose) drawerClose.addEventListener("click", closeSyllabusDrawer);
  if (backdrop) backdrop.addEventListener("click", closeSyllabusDrawer);
  document.addEventListener("keydown", function (e) {
    if (e.key === "Escape") {
      setOpen(false);
      closeSyllabusDrawer();
    }
  });

  /* ----- One-click Course, Web Stack & Plan Pre-selection on Enroll ----- */
  var courseSelect = document.getElementById("course_pick");
  var planSelect = document.getElementById("plan_tier");
  var webStackGroup = document.getElementById("webStackGroup");
  var webStackSelect = document.getElementById("web_stack");

  function syncWebStackVisibility(preferredStack) {
    if (!courseSelect || !webStackGroup || !webStackSelect) return;
    var val = (courseSelect.value || "").toLowerCase();
    var isWebCourse = val.indexOf("web") !== -1;
    webStackGroup.hidden = !isWebCourse;
    webStackSelect.disabled = !isWebCourse;
    webStackSelect.required = isWebCourse;
    if (!isWebCourse) {
      webStackSelect.selectedIndex = 0;
    } else if (preferredStack) {
      for (var s = 0; s < webStackSelect.options.length; s++) {
        if (webStackSelect.options[s].value === preferredStack) {
          webStackSelect.selectedIndex = s;
          webStackSelect.classList.add("is-highlighted");
          setTimeout(function () { webStackSelect.classList.remove("is-highlighted"); }, 1600);
          break;
        }
      }
    }
  }

  if (courseSelect) {
    courseSelect.addEventListener("change", function () {
      syncWebStackVisibility();
    });
    syncWebStackVisibility();
  }

  document.addEventListener("click", function (e) {
    var btnEl = e.target.closest ? e.target.closest("[data-enroll-course]") : null;
    if (!btnEl) return;
    var targetCourse = btnEl.getAttribute("data-enroll-course") || "";
    var targetPlan = btnEl.getAttribute("data-enroll-plan") || "";
    var targetStack = btnEl.getAttribute("data-enroll-stack") || "";
    closeSyllabusDrawer();
    if (planSelect && targetPlan) {
      for (var p = 0; p < planSelect.options.length; p++) {
        if (planSelect.options[p].value === targetPlan || planSelect.options[p].value.indexOf(targetPlan) !== -1) {
          planSelect.selectedIndex = p;
          planSelect.classList.add("is-highlighted");
          setTimeout(function () { planSelect.classList.remove("is-highlighted"); }, 1600);
          break;
        }
      }
    }
    if (!courseSelect || !targetCourse) return;
    for (var i = 0; i < courseSelect.options.length; i++) {
      if (courseSelect.options[i].value === targetCourse) {
        courseSelect.selectedIndex = i;
        courseSelect.classList.add("is-highlighted");
        syncWebStackVisibility(targetStack);
        courseSelect.dispatchEvent(new Event("change", { bubbles: true }));
        setTimeout(function () {
          courseSelect.classList.remove("is-highlighted");
        }, 1600);
        break;
      }
    }
  });

  /* ----- Visual Sequential "How It Works" Pipeline ----- */
  var howFlow = document.getElementById("howFlow");
  var hfSteps = Array.prototype.slice.call(document.querySelectorAll("#howFlow .hf-step"));
  if (hfSteps.length) {
    var flowIdx = 0;
    var flowPaused = false;
    var flowTickCount = 0;
    var flowHandoffTimer = 0;

    function applyFlowClasses(litIdx, currentIdx, passedUpTo) {
      hfSteps.forEach(function (step, i) {
        step.classList.toggle("is-lit", i <= litIdx);
        step.classList.toggle("is-current", i === currentIdx);
        step.classList.toggle("is-passed", i < passedUpTo);
      });
    }

    function activateFlow(idx, immediate) {
      clearTimeout(flowHandoffTimer);
      var prevIdx = flowIdx;
      flowIdx = idx;
      if (immediate || reduce || idx !== prevIdx + 1) {
        applyFlowClasses(idx, idx, idx);
        return;
      }
      // First glide the connector beam from the completed step, then smoothly illuminate the next card
      applyFlowClasses(prevIdx, prevIdx, idx);
      flowHandoffTimer = setTimeout(function () {
        applyFlowClasses(idx, idx, idx);
      }, 170);
    }

    hfSteps.forEach(function (step, idx) {
      step.addEventListener("click", function () {
        activateFlow(idx, true);
        flowTickCount = 0;
      });
    });

    if (reduce) {
      activateFlow(hfSteps.length - 1, true);
    } else {
      activateFlow(0, true);
      if (howFlow) {
        howFlow.addEventListener("pointerenter", function () { flowPaused = true; });
        howFlow.addEventListener("pointerleave", function () { flowPaused = false; });
      }
      var flowInView = true;
      if ("IntersectionObserver" in window && howFlow) {
        var howIo = new IntersectionObserver(function (entries) {
          flowInView = entries[0] ? entries[0].isIntersecting : true;
        }, { threshold: 0.05 });
        howIo.observe(howFlow);
      }
      setInterval(function () {
        if (flowPaused || !flowInView || document.hidden) return;
        flowTickCount++;
        // Brief 1-tick pause after all 5 steps complete before cycling back smoothly
        if (flowIdx === hfSteps.length - 1) {
          if (flowTickCount < 2) return;
          flowTickCount = 0;
          activateFlow(0, false);
          return;
        }
        flowTickCount = 0;
        activateFlow(flowIdx + 1, false);
      }, 1350);
    }
  }

  /* ----- Enrollment Form Progress + AJAX Digital Student Pass ----- */
  var f = document.getElementById("enrollmentForm");
  var formProgressBar = document.getElementById("formProgressBar");
  var formProgressPct = document.getElementById("formProgressPct");
  var enrollFeedback = document.getElementById("enrollFeedback");
  var studentPass = document.getElementById("studentPass");
  var passCodeEl = document.getElementById("passCode");
  var passNameEl = document.getElementById("passName");
  var passCourseEl = document.getElementById("passCourse");
  var passResetBtn = document.getElementById("passResetBtn");

  var resumeInput = document.getElementById("resume");
  var resumeFileLabel = document.getElementById("resumeFileLabel");
  if (resumeInput && resumeFileLabel) {
    var defaultResumeText = resumeFileLabel.textContent;
    resumeInput.addEventListener("change", function () {
      var file = resumeInput.files && resumeInput.files[0];
      resumeFileLabel.textContent = file ? file.name : defaultResumeText;
    });
  }

  function updateFormProgress() {
    if (!f || !formProgressBar || !formProgressPct) return;
    var requiredFields = Array.prototype.slice.call(f.querySelectorAll("[required]"));
    if (!requiredFields.length) return;
    var filled = 0;
    requiredFields.forEach(function (field) {
      if (field.type === "checkbox") {
        if (field.checked) filled++;
      } else if (field.value.trim() !== "") {
        filled++;
      }
    });
    var pct = Math.round((filled / requiredFields.length) * 100);
    formProgressBar.style.transform = "scaleX(" + (pct / 100).toFixed(3) + ")";
    formProgressPct.textContent = pct + "% complete";
  }

  if (f) {
    f.addEventListener("input", updateFormProgress);
    f.addEventListener("change", updateFormProgress);
    updateFormProgress();

    var isSubmittingEnroll = false;
    var lockSeatBtn = document.getElementById("lockSeatBtn");

    var enquireBtn = document.getElementById("enquireSubmitBtn") || f.querySelector("button[type=submit]");
    var enquireLabel = enquireBtn && enquireBtn.querySelector(".btn-label");
    var idleEnquiryText = enquireLabel && enquireLabel.textContent;

    function setEnrollButtonsBusy(busy, activeMode) {
      if (enquireBtn) {
        enquireBtn.disabled = busy;
        var sending = busy && activeMode === "enquire";
        if (sending) enquireBtn.setAttribute("aria-busy", "true");
        else enquireBtn.removeAttribute("aria-busy");
        if (enquireLabel) enquireLabel.textContent = sending ? "Sending enquiry…" : idleEnquiryText;
      }
      if (lockSeatBtn) {
        lockSeatBtn.disabled = busy;
        if (busy) lockSeatBtn.setAttribute("aria-busy", "true");
        else lockSeatBtn.removeAttribute("aria-busy");
        var payLabel = lockSeatBtn.querySelector(".btn-label");
        var amt = lockSeatBtn.getAttribute("data-seat-amount") || "500";
        if (payLabel) payLabel.textContent = (busy && activeMode === "pay") ? "Preparing PayU\u2026" : ("Lock My Seat \u00b7 \u20b9" + amt);
      }
    }

    function submitPayUCheckout(checkout) {
      var form = document.createElement("form");
      form.method = "POST";
      form.action = checkout.action;
      form.style.display = "none";
      var fields = checkout.fields || {};
      Object.keys(fields).forEach(function (k) {
        var inp = document.createElement("input");
        inp.type = "hidden";
        inp.name = k;
        inp.value = String(fields[k] == null ? "" : fields[k]);
        form.appendChild(inp);
      });
      document.body.appendChild(form);
      form.submit();
    }

    if (lockSeatBtn) {
      lockSeatBtn.addEventListener("click", function () {
        if (isSubmittingEnroll) return;
        if (courseSelect && !courseSelect.value.trim()) {
          if (enrollFeedback) {
            enrollFeedback.innerHTML =
              '<div class="form-alert" role="alert"><span class="alert-mark">!</span>Please select an interested course before locking your seat.</div>';
          }
          courseSelect.focus();
          return;
        }
        if (!f.checkValidity()) {
          f.reportValidity();
          return;
        }

        isSubmittingEnroll = true;
        setEnrollButtonsBusy(true, "pay");
        if (enrollFeedback) enrollFeedback.innerHTML = "";

        var payUrl = lockSeatBtn.getAttribute("data-pay-url") || "payment/create-order";
        fetch(payUrl, {
          method: "POST",
          headers: { Accept: "application/json", "X-Requested-With": "XMLHttpRequest" },
          body: new FormData(f)
        })
          .then(function (res) {
            return res.json().catch(function () {
              return { ok: false, message: "Unexpected server response." };
            });
          })
          .then(function (data) {
            if (data && data.ok && data.payment_link_url) {
              if (data.is_local_host && data.status_url) {
                var payWin = window.open(data.payment_link_url, "_blank", "noopener");
                if (payWin) {
                  window.location.href = data.status_url;
                  return;
                }
              }
              window.location.href = data.payment_link_url;
              return;
            }
            if (data && data.ok && data.checkout && data.checkout.action) {
              submitPayUCheckout(data.checkout);
              return;
            }
            if (data && data.ok && data.status_url) {
              window.location.href = data.status_url;
              return;
            }
            isSubmittingEnroll = false;
            setEnrollButtonsBusy(false, "pay");
            if (enrollFeedback) {
              enrollFeedback.innerHTML =
                '<div class="form-alert" role="alert"><span class="alert-mark">!</span>' +
                escapeHtml((data && data.message) || "Unable to start payment. Please try again.") +
                "</div>";
            }
          })
          .catch(function () {
            isSubmittingEnroll = false;
            setEnrollButtonsBusy(false, "pay");
            if (enrollFeedback) {
              enrollFeedback.innerHTML =
                '<div class="form-alert" role="alert"><span class="alert-mark">!</span>Network error. Please try again.</div>';
            }
          });
      });
    }

    f.addEventListener("submit", function (event) {
      if (isSubmittingEnroll) {
        event.preventDefault();
        return;
      }
      if (!f.checkValidity()) {
        event.preventDefault();
        f.reportValidity();
        return;
      }

      if (!window.fetch) return; // Fallback to normal POST
      event.preventDefault();

      isSubmittingEnroll = true;
      setEnrollButtonsBusy(true, "enquire");
      if (enrollFeedback) enrollFeedback.innerHTML = "";

      fetch(f.action, {
        method: "POST",
        headers: { Accept: "application/json", "X-Requested-With": "XMLHttpRequest" },
        body: new FormData(f)
      })
        .then(function (res) {
          return res.json().catch(function () {
            return { ok: false, message: "Unexpected server response." };
          });
        })
        .then(function (data) {
          if (data && data.ok && studentPass) {
            var nameInput = document.getElementById("name");
            if (passCodeEl) passCodeEl.textContent = data.enrollment_code || "WKT-2026";
            if (passNameEl) passNameEl.textContent = nameInput ? nameInput.value.trim() : "Student";
            if (passCourseEl) {
              var baseCourseText = courseSelect && courseSelect.value ? courseSelect.value : "Career Track";
              var chosenStackText = (webStackSelect && !webStackSelect.disabled && webStackSelect.value) ? webStackSelect.value : "";
              passCourseEl.textContent = chosenStackText ? (baseCourseText + " (" + chosenStackText + ")") : baseCourseText;
            }
            f.hidden = true;
            studentPass.hidden = false;
            f.reset();
            syncWebStackVisibility();
            if (resumeFileLabel) resumeFileLabel.textContent = "Upload PDF or Word resume (Required \u00b7 Max 5 MB)";
            updateFormProgress();
          } else if (enrollFeedback) {
            enrollFeedback.innerHTML =
              '<div class="form-alert" role="alert"><span class="alert-mark">!</span>' +
              escapeHtml((data && data.message) || "Please check your details and try again.") +
              "</div>";
          }
        })
        .catch(function () {
          if (enrollFeedback) {
            enrollFeedback.innerHTML =
              '<div class="form-alert" role="alert"><span class="alert-mark">!</span>Network error. Please try again.</div>';
          }
        })
        .finally(function () {
          isSubmittingEnroll = false;
          setEnrollButtonsBusy(false, "enquire");
        });
    });
  }

  if (passResetBtn && f && studentPass) {
    passResetBtn.addEventListener("click", function () {
      studentPass.hidden = true;
      f.hidden = false;
      updateFormProgress();
    });
  }

  /* ----- Copy-to-Clipboard in Contact Hub ----- */
  document.querySelectorAll(".copy-btn").forEach(function (copyBtn) {
    var origLabel = copyBtn.textContent;
    copyBtn.addEventListener("click", function () {
      var val = copyBtn.getAttribute("data-copy") || "";
      if (!val || !navigator.clipboard) return;
      navigator.clipboard.writeText(val).then(function () {
        copyBtn.textContent = "Copied \u2713";
        copyBtn.classList.add("is-copied");
        setTimeout(function () {
          copyBtn.textContent = origLabel;
          copyBtn.classList.remove("is-copied");
        }, 1600);
      });
    });
  });

  /* ----- Zero-Layout-Thrash Scroll-Spy + Sliding Pill Glider + Progress Bar ----- */
  var navLinksEl = document.getElementById("navLinks");
  var navGlider = document.getElementById("navGlider");
  var navCta = document.getElementById("navCta");
  var navAnchors = Array.prototype.slice.call(
    document.querySelectorAll(".links > a, .links > .nav-dd > .nav-dd-trigger")
  );
  var anchorBySection = {};
  navAnchors.forEach(function (a) {
    var href = a.getAttribute("href") || "";
    if (href.charAt(0) === "#") anchorBySection[href.slice(1)] = a;
    var extra = a.getAttribute("data-sections");
    if (extra) {
      extra.split(",").forEach(function (sec) {
        sec = sec.trim();
        if (sec) anchorBySection[sec] = a;
      });
    }
  });

  var trackedSections = ["home", "about", "course", "how", "contact"]
    .map(function (id) {
      var el = document.getElementById(id);
      return el ? { id: id, el: el } : null;
    })
    .filter(Boolean);

  var isHoveringNav = false;
  var lastActiveSecId = null;
  var cachedSectionTops = [];
  var cachedDocHeight = 1;
  var cachedDocScrollRange = 1;
  var cachedWinHeight = window.innerHeight || 800;
  var cachedNavMetrics = new Map();

  var bar = document.createElement("div");
  bar.className = "wn-progress";
  bar.setAttribute("aria-hidden", "true");

  var top = document.createElement("button");
  top.type = "button";
  top.className = "wn-top";
  top.setAttribute("aria-label", "Back to top");
  top.innerHTML =
    '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 19V5M5 12l7-7 7 7"/></svg>';
  document.body.appendChild(bar);
  document.body.appendChild(top);

  top.addEventListener("click", function () {
    if (lenis) {
      lenis.scrollTo(0, { duration: 1.0 });
    } else {
      window.scrollTo({ top: 0, behavior: reduce ? "auto" : "smooth" });
    }
  });

  function refreshScrollMetrics() {
    var y = window.pageYOffset || document.documentElement.scrollTop || 0;
    cachedWinHeight = window.innerHeight || 800;
    cachedDocHeight = Math.max(document.body.scrollHeight, document.documentElement.scrollHeight);
    cachedDocScrollRange = Math.max(1, cachedDocHeight - cachedWinHeight);
    cachedSectionTops = trackedSections.map(function (s) {
      return { id: s.id, top: s.el.getBoundingClientRect().top + y };
    });

    cachedNavMetrics.clear();
    if (navLinksEl && window.innerWidth > 960) {
      var nr = navLinksEl.getBoundingClientRect();
      navAnchors.forEach(function (a) {
        var ar = a.getBoundingClientRect();
        if (ar.width) {
          cachedNavMetrics.set(a, { left: ar.left - nr.left, width: ar.width });
        }
      });
    }
    syncActiveNavGlider(true);
    onScrollFrame(y, true);
  }

  function positionNavGlider(target) {
    if (!navGlider || !navLinksEl || window.innerWidth <= 960) {
      if (navGlider) navGlider.style.opacity = "0";
      return;
    }
    if (!target) {
      navGlider.style.opacity = "0";
      navAnchors.forEach(function (a) { a.classList.remove("is-glided"); });
      return;
    }
    var m = cachedNavMetrics.get(target);
    if (!m) {
      var nr = navLinksEl.getBoundingClientRect();
      var ar = target.getBoundingClientRect();
      if (!ar.width) return;
      m = { left: ar.left - nr.left, width: ar.width };
      cachedNavMetrics.set(target, m);
    }
    navGlider.style.opacity = "1";
    navGlider.style.width = m.width.toFixed(1) + "px";
    navGlider.style.transform = "translate3d(" + m.left.toFixed(1) + "px, 0, 0)";
    navAnchors.forEach(function (a) {
      a.classList.toggle("is-glided", a === target);
    });
  }

  function getActiveSectionId(y) {
    if (!cachedSectionTops.length) return "home";
    if (cachedWinHeight + y >= cachedDocHeight - 48) {
      return "contact";
    }
    var triggerY = y + 96;
    var activeId = "home";
    for (var i = 0; i < cachedSectionTops.length; i++) {
      if (cachedSectionTops[i].top <= triggerY) {
        activeId = cachedSectionTops[i].id;
      }
    }
    return activeId;
  }

  function syncActiveNavGlider(force, scrollYVal) {
    if (!navLinksEl || !navAnchors.length) return;
    var y = typeof scrollYVal === "number" ? scrollYVal : (window.scrollY || window.pageYOffset || 0);
    var secId = getActiveSectionId(y);
    if (!force && secId === lastActiveSecId) return;
    lastActiveSecId = secId;

    var activeLink = anchorBySection[secId] || null;
    navAnchors.forEach(function (a) {
      a.classList.toggle("active", a === activeLink);
    });
    if (!isHoveringNav) {
      positionNavGlider(activeLink);
    }
  }

  if (navLinksEl && navAnchors.length) {
    navAnchors.forEach(function (a) {
      a.addEventListener("pointerenter", function () {
        isHoveringNav = true;
        positionNavGlider(a);
      });
      a.addEventListener("click", function () {
        navAnchors.forEach(function (x) { x.classList.toggle("active", x === a); });
        if (navCta) navCta.classList.remove("is-current");
        positionNavGlider(a);
      });
    });

    navLinksEl.addEventListener("pointerenter", function () {
      isHoveringNav = true;
    });
    navLinksEl.addEventListener("pointerleave", function () {
      isHoveringNav = false;
      syncActiveNavGlider(true);
    });
  }

  /* ----- GSAP + ScrollTrigger Entrance, Staggered Cards & Lightweight Ring Parallax ----- */
  if (hasGsap && !reduce) {
    var gsap = window.gsap;
    var ScrollTrigger = window.ScrollTrigger;
    ScrollTrigger.config({ ignoreMobileResize: true });

    gsap.from(".hero-anim", {
      y: 28,
      opacity: 0,
      duration: 0.85,
      stagger: 0.09,
      ease: "power3.out",
      clearProps: "transform"
    });

    var revealGroups = [
      ".feat-grid .fi",
      "#about .cards3 .fc",
      "#course .grid .cc",
      "#partners .pwrap",
      "#how .how-flow .hf-step"
    ];

    revealGroups.forEach(function (selector) {
      var items = gsap.utils.toArray(selector);
      if (!items.length) return;
      gsap.from(items, {
        y: 44,
        opacity: 0,
        duration: 0.8,
        stagger: 0.1,
        ease: "power3.out",
        clearProps: "transform",
        scrollTrigger: {
          trigger: items[0].parentElement || items[0],
          start: "top 86%",
          once: true
        }
      });
    });

    gsap.utils.toArray(".rv").forEach(function (el) {
      if (
        el.classList.contains("fc") ||
        el.classList.contains("cc") ||
        el.classList.contains("pwrap") ||
        el.classList.contains("hf-step")
      ) {
        return;
      }
      gsap.from(el, {
        y: 34,
        opacity: 0,
        duration: 0.8,
        ease: "power3.out",
        clearProps: "transform",
        scrollTrigger: {
          trigger: el,
          start: "top 88%",
          once: true
        }
      });
    });

    if (window.innerWidth >= 900) {
      gsap.utils.toArray("[data-parallax]").forEach(function (el) {
        var speed = parseFloat(el.getAttribute("data-parallax") || "0") || 0;
        var shift = Math.round(Math.max(-65, Math.min(65, speed * 320)));
        var hostSection = el.closest("header, section") || el;
        gsap.fromTo(
          el,
          { y: -shift },
          {
            y: shift,
            ease: "none",
            force3D: true,
            scrollTrigger: {
              trigger: hostSection,
              start: "top bottom",
              end: "bottom top",
              scrub: true
            }
          }
        );
      });
    }
  } else {
    var rv = document.querySelectorAll(".rv");
    if ("IntersectionObserver" in window && !reduce) {
      var ro = new IntersectionObserver(
        function (es) {
          es.forEach(function (e) {
            if (!e.isIntersecting) return;
            e.target.classList.add("in");
            ro.unobserve(e.target);
          });
        },
        { threshold: 0.14 }
      );
      rv.forEach(function (el) {
        ro.observe(el);
      });
    } else {
      rv.forEach(function (el) {
        el.classList.add("in");
      });
    }
  }

  /* ----- Card Spotlight Pointer Tracking (About Bento + Partner Cards) ----- */
  document.querySelectorAll(".pc, .fc").forEach(function (c) {
    c.addEventListener("pointermove", function (e) {
      var r = c.getBoundingClientRect();
      c.style.setProperty("--mx", e.clientX - r.left + "px");
      c.style.setProperty("--my", e.clientY - r.top + "px");
    });
  });

  /* ----- Smooth Anchor Scroll (Lands cleanly on exact top edge of target section) ----- */
  document.querySelectorAll('a[href^="#"]').forEach(function (a) {
    a.addEventListener("click", function (e) {
      var id = a.getAttribute("href");
      if (!id || id.length < 2) return;
      var t = document.querySelector(id);
      if (!t) return;
      e.preventDefault();

      var curY = window.pageYOffset || document.documentElement.scrollTop || 0;
      var maxScroll = Math.max(
        0,
        Math.max(document.body.scrollHeight, document.documentElement.scrollHeight) - window.innerHeight
      );
      var targetY =
        id === "#home"
          ? 0
          : Math.min(maxScroll, Math.max(0, Math.round(curY + t.getBoundingClientRect().top)));

      if (lenis) {
        lenis.scrollTo(targetY, { duration: 0.88 });
      } else {
        window.scrollTo({
          top: targetY,
          behavior: reduce ? "auto" : "smooth"
        });
      }

      if (t.id === "enroll" && window.innerWidth > 900) {
        setTimeout(
          function () {
            var n = document.getElementById("name");
            if (n) n.focus({ preventScroll: true });
          },
          reduce ? 0 : 750
        );
      }
    });
  });

  /* ----- Unified Zero-Layout-Thrash Scroll Progress & Nav Elevation ----- */
  var wasTopVisible = null;
  var wasNavScrolled = null;
  function onScrollFrame(scrollYVal, force) {
    var y = typeof scrollYVal === "number" ? scrollYVal : (window.pageYOffset || 0);
    bar.style.transform = "scaleX(" + Math.min(1, Math.max(0, y / cachedDocScrollRange)).toFixed(4) + ")";

    var showTop = y > 700;
    if (force || showTop !== wasTopVisible) {
      wasTopVisible = showTop;
      top.classList.toggle("show", showTop);
    }

    var scrolled = y > 24;
    if (force || scrolled !== wasNavScrolled) {
      wasNavScrolled = scrolled;
      if (nav) nav.classList.toggle("is-scrolled", scrolled);
    }

    syncActiveNavGlider(false, y);
  }

  var resizeTimer = 0;
  function handleResizeMetrics() {
    clearTimeout(resizeTimer);
    resizeTimer = setTimeout(refreshScrollMetrics, 120);
  }
  window.addEventListener("load", refreshScrollMetrics);
  window.addEventListener("resize", handleResizeMetrics);
  if (document.fonts && document.fonts.ready) {
    document.fonts.ready.then(refreshScrollMetrics);
  }

  if (lenis && typeof lenis.on === "function") {
    lenis.on("scroll", function (e) {
      var y = e && typeof e.scroll === "number" ? e.scroll : (window.pageYOffset || 0);
      onScrollFrame(y, false);
    });
  } else {
    var scrollRaf = 0;
    window.addEventListener(
      "scroll",
      function () {
        if (!scrollRaf) {
          scrollRaf = requestAnimationFrame(function () {
            scrollRaf = 0;
            onScrollFrame(window.pageYOffset || 0, false);
          });
        }
      },
      { passive: true }
    );
  }

  /* ----- Interactive Mentor Cards (Role Filter + Touch Tap Toggle) ----- */
  var mentorCards = Array.prototype.slice.call(document.querySelectorAll(".tm-card"));
  var mentorFilterBtns = Array.prototype.slice.call(document.querySelectorAll("[data-mentor-filter]"));
  var mentorRoleSelect = document.getElementById("mentorRole");
  var mentorVisibleCount = document.getElementById("mentorVisibleCount");

  function filterMentors(filter) {
    if (mentorRoleSelect) mentorRoleSelect.value = filter;
    mentorFilterBtns.forEach(function (btn) {
      var active = btn.dataset.mentorFilter === filter;
      btn.classList.toggle("is-active", active);
      btn.setAttribute("aria-pressed", String(active));
    });
    var visibleCount = 0;
    mentorCards.forEach(function (card) {
      card.classList.remove("is-open");
      var show = filter === "all" || card.dataset.role === filter;
      card.classList.toggle("is-filtered-out", !show);
      if (show) {
        card.style.opacity = "1";
        card.style.transform = "none";
        visibleCount++;
      }
    });
    if (mentorVisibleCount) mentorVisibleCount.textContent = String(visibleCount);
    refreshScrollMetrics();
  }

  mentorFilterBtns.forEach(function (btn) {
    btn.addEventListener("click", function () { filterMentors(btn.dataset.mentorFilter); });
  });
  if (mentorRoleSelect) {
    mentorRoleSelect.addEventListener("change", function () { filterMentors(mentorRoleSelect.value); });
    if (mentorRoleSelect.value !== "all") filterMentors(mentorRoleSelect.value);
  }

  if (mentorCards.length) {
    mentorCards.forEach(function (card) {
      card.addEventListener("click", function (e) {
        if (!window.matchMedia("(hover: none)").matches) return;
        var wasOpen = card.classList.contains("is-open");
        mentorCards.forEach(function (c) { c.classList.remove("is-open"); });
        if (!wasOpen) card.classList.add("is-open");
        e.stopPropagation();
      });
    });
    document.addEventListener("click", function () {
      mentorCards.forEach(function (c) { c.classList.remove("is-open"); });
    });
  }

  refreshScrollMetrics();
})();
