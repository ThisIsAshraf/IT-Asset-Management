/**
 * Global Email Recipient Chip & Autocomplete Picker
 * Automatically upgrades all To / CC / BCC inputs across the application
 * with searchable Users, Employees, and Vendors while allowing manual email entry.
 */
(function () {
  "use strict";

  const TARGET_NAMES = new Set([
    "employee_email",
    "email_cc",
    "email_bcc",
    "to_email",
    "cc_emails",
    "bcc_emails",
  ]);

  const EMAIL_RE = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;
  let directoryPromise = null;
  let directoryCache = [];

  function injectStyles() {
    if (document.getElementById("nsgRecipientPickerStyles")) return;
    const style = document.createElement("style");
    style.id = "nsgRecipientPickerStyles";
    style.textContent = `
            .nsg-rp-wrap {
                position: relative;
                display: flex;
                flex-wrap: wrap;
                align-items: center;
                gap: 4px;
                min-height: 31px;
                padding: 3px 6px;
                background-color: #ffffff;
                border: 1px solid #cbd5e1;
                border-radius: 5px;
                cursor: text;
                transition: border-color 0.15s ease, box-shadow 0.15s ease;
            }
            .nsg-rp-wrap:focus-within {
                border-color: #3b82f6;
                box-shadow: 0 0 0 0.16rem rgba(59, 130, 246, 0.18);
            }
            .nsg-rp-chip {
                display: inline-flex;
                align-items: center;
                gap: 4px;
                background: #eff6ff;
                color: #1e40af;
                border: 1px solid #bfdbfe;
                border-radius: 4px;
                padding: 1px 6px;
                font-size: 0.76rem;
                font-weight: 500;
                line-height: 1.35;
                max-width: 100%;
            }
            .nsg-rp-chip-text {
                overflow: hidden;
                text-overflow: ellipsis;
                white-space: nowrap;
            }
            .nsg-rp-chip-remove {
                border: none;
                background: transparent;
                color: #1d4ed8;
                font-size: 0.85rem;
                line-height: 1;
                padding: 0 2px;
                cursor: pointer;
                opacity: 0.75;
            }
            .nsg-rp-chip-remove:hover {
                opacity: 1;
                color: #dc2626;
            }
            .nsg-rp-input {
                border: none !important;
                outline: none !important;
                box-shadow: none !important;
                flex: 1 1 130px;
                min-width: 110px;
                font-size: 0.8rem;
                padding: 1px 2px;
                background: transparent;
                color: #111827;
            }
            .nsg-rp-dropdown {
                position: absolute;
                left: 0;
                right: 0;
                top: calc(100% + 2px);
                z-index: 1085;
                background: #ffffff;
                border: 1px solid #cbd5e1;
                border-radius: 6px;
                box-shadow: 0 10px 25px rgba(15, 23, 42, 0.14);
                max-height: 235px;
                overflow-y: auto;
                display: none;
            }
            .nsg-rp-dropdown.show {
                display: block;
            }
            .nsg-rp-item {
                padding: 6px 10px;
                cursor: pointer;
                border-bottom: 1px solid #f1f5f9;
                display: flex;
                justify-content: space-between;
                align-items: center;
                gap: 8px;
                font-size: 0.78rem;
            }
            .nsg-rp-item:last-child {
                border-bottom: none;
            }
            .nsg-rp-item:hover,
            .nsg-rp-item.active {
                background-color: #eff6ff;
            }
            .nsg-rp-badge {
                font-size: 0.66rem;
                padding: 1px 6px;
                border-radius: 999px;
                background: #f1f5f9;
                color: #475569;
                border: 1px solid #e2e8f0;
                white-space: nowrap;
            }
        `;
    document.head.appendChild(style);
  }

  function loadDirectory() {
    if (directoryPromise) return directoryPromise;
    directoryPromise = fetch("index.php?page=api-email-recipients", {
      credentials: "same-origin",
      headers: { Accept: "application/json" },
    })
      .then((r) => (r.ok ? r.json() : { recipients: [] }))
      .then((data) => {
        directoryCache = Array.isArray(data.recipients) ? data.recipients : [];
        return directoryCache;
      })
      .catch(() => {
        directoryCache = [];
        return directoryCache;
      });
    return directoryPromise;
  }

  function parseEmails(raw) {
    return String(raw || "")
      .split(/[,;\r\n]+/)
      .map((s) => s.trim())
      .filter(Boolean);
  }

  function attachPicker(origInput) {
    if (!origInput || origInput.dataset.nsgRpAttached === "1") return;
    origInput.dataset.nsgRpAttached = "1";

    const isSingle = origInput.name === "employee_email";
    const placeholderText =
      origInput.getAttribute("placeholder") || "Type name or email...";

    // Keep original input in DOM & form submission, hidden visually
    const origRequired = origInput.hasAttribute("required");
    origInput.removeAttribute("required");
    origInput.style.display = "none";

    const wrap = document.createElement("div");
    wrap.className = "nsg-rp-wrap";

    const typeInput = document.createElement("input");
    typeInput.type = "text";
    typeInput.className = "nsg-rp-input";
    typeInput.autocomplete = "off";
    typeInput.placeholder = placeholderText;
    if (origRequired) {
      typeInput.dataset.origRequired = "1";
    }

    const dropdown = document.createElement("div");
    dropdown.className = "nsg-rp-dropdown";

    wrap.appendChild(typeInput);
    wrap.appendChild(dropdown);
    origInput.parentNode.insertBefore(wrap, origInput.nextSibling);

    let chips = [];
    let activeIdx = -1;
    let currentMatches = [];

    function findDisplayLabel(email) {
      const lower = email.toLowerCase();
      const hit = directoryCache.find((d) => d.email.toLowerCase() === lower);
      return hit ? `${hit.name} <${hit.email}>` : email;
    }

    function syncToOriginal(skipRender) {
      origInput.value = chips.join(", ");
      if (origRequired) {
        origInput.required = chips.length === 0;
        typeInput.required = chips.length === 0;
      }
      if (!skipRender) {
        renderChips();
      }
    }

    function renderChips() {
      wrap.querySelectorAll(".nsg-rp-chip").forEach((el) => el.remove());
      chips.forEach((email, index) => {
        const chip = document.createElement("span");
        chip.className = "nsg-rp-chip";
        chip.title = email;

        const txt = document.createElement("span");
        txt.className = "nsg-rp-chip-text";
        txt.textContent = findDisplayLabel(email);

        const rm = document.createElement("button");
        rm.type = "button";
        rm.className = "nsg-rp-chip-remove";
        rm.innerHTML = "&times;";
        rm.title = "Remove " + email;
        rm.addEventListener("click", function (ev) {
          ev.stopPropagation();
          chips.splice(index, 1);
          syncToOriginal(false);
        });

        chip.appendChild(txt);
        chip.appendChild(rm);
        wrap.insertBefore(chip, typeInput);
      });

      typeInput.placeholder =
        chips.length > 0 ? (isSingle ? "" : "Add another...") : placeholderText;
    }

    function addEmail(rawEmail) {
      const parts = parseEmails(rawEmail);
      let added = false;
      parts.forEach((part) => {
        // Support "Name <email@domain.com>" paste format
        const angleMatch = part.match(/<([^>]+)>/);
        const clean = (angleMatch ? angleMatch[1] : part).trim();
        if (!EMAIL_RE.test(clean)) return;

        if (isSingle) {
          chips = [clean];
          added = true;
        } else if (
          !chips.some((c) => c.toLowerCase() === clean.toLowerCase())
        ) {
          chips.push(clean);
          added = true;
        }
      });

      if (added) {
        typeInput.value = "";
        hideDropdown();
        syncToOriginal(false);
      }
      return added;
    }

    function hideDropdown() {
      dropdown.classList.remove("show");
      dropdown.innerHTML = "";
      currentMatches = [];
      activeIdx = -1;
    }

    function showSuggestions(query) {
      const q = String(query || "")
        .trim()
        .toLowerCase();
      const selectedSet = new Set(chips.map((c) => c.toLowerCase()));

      const matches = directoryCache
        .filter((item) => {
          if (selectedSet.has(item.email.toLowerCase())) return false;
          if (q === "") return true;
          return (
            item.name.toLowerCase().includes(q) ||
            item.email.toLowerCase().includes(q) ||
            (item.meta && item.meta.toLowerCase().includes(q))
          );
        })
        .slice(0, 12);

      currentMatches = matches;
      activeIdx = matches.length > 0 ? 0 : -1;
      dropdown.innerHTML = "";

      if (matches.length === 0) {
        if (EMAIL_RE.test(q)) {
          const manualRow = document.createElement("div");
          manualRow.className = "nsg-rp-item active";
          manualRow.innerHTML = `<div><strong>Use manual email:</strong> <span class="font-monospace text-primary">${escapeHtml(q)}</span></div><span class="nsg-rp-badge">Press Enter</span>`;
          manualRow.addEventListener("mousedown", function (ev) {
            ev.preventDefault();
            addEmail(q);
          });
          dropdown.appendChild(manualRow);
          dropdown.classList.add("show");
        } else {
          hideDropdown();
        }
        return;
      }

      matches.forEach((item, idx) => {
        const row = document.createElement("div");
        row.className = "nsg-rp-item" + (idx === 0 ? " active" : "");
        row.innerHTML = `
                    <div class="text-truncate">
                        <div class="fw-semibold text-dark text-truncate">${escapeHtml(item.name)}</div>
                        <div class="text-secondary small font-monospace text-truncate">${escapeHtml(item.email)}${item.meta ? " · " + escapeHtml(item.meta) : ""}</div>
                    </div>
                    <span class="nsg-rp-badge">${escapeHtml(item.type || "User")}</span>
                `;
        row.addEventListener("mousedown", function (ev) {
          ev.preventDefault();
          addEmail(item.email);
          typeInput.focus();
        });
        dropdown.appendChild(row);
      });

      dropdown.classList.add("show");
    }

    function highlightActive() {
      const items = dropdown.querySelectorAll(".nsg-rp-item");
      items.forEach((el, idx) => {
        el.classList.toggle("active", idx === activeIdx);
      });
    }

    wrap.addEventListener("click", () => typeInput.focus());

    typeInput.addEventListener("focus", () => {
      loadDirectory().then(() => showSuggestions(typeInput.value));
    });

    typeInput.addEventListener("input", () => {
      const val = typeInput.value;
      if (val.includes(",") || val.includes(";")) {
        if (addEmail(val)) return;
      }
      loadDirectory().then(() => showSuggestions(typeInput.value));
    });

    typeInput.addEventListener("keydown", (ev) => {
      if (ev.key === "ArrowDown" && currentMatches.length > 0) {
        ev.preventDefault();
        activeIdx = (activeIdx + 1) % currentMatches.length;
        highlightActive();
      } else if (ev.key === "ArrowUp" && currentMatches.length > 0) {
        ev.preventDefault();
        activeIdx =
          (activeIdx - 1 + currentMatches.length) % currentMatches.length;
        highlightActive();
      } else if (ev.key === "Enter" || ev.key === "Tab") {
        const typed = typeInput.value.trim();
        if (
          dropdown.classList.contains("show") &&
          activeIdx >= 0 &&
          currentMatches[activeIdx]
        ) {
          ev.preventDefault();
          addEmail(currentMatches[activeIdx].email);
        } else if (typed !== "") {
          if (addEmail(typed) && ev.key === "Enter") {
            ev.preventDefault();
          }
        }
      } else if (
        ev.key === "Backspace" &&
        typeInput.value === "" &&
        chips.length > 0
      ) {
        chips.pop();
        syncToOriginal(false);
      } else if (ev.key === "Escape") {
        hideDropdown();
      }
    });

    typeInput.addEventListener("blur", () => {
      const typed = typeInput.value.trim();
      if (typed !== "") {
        addEmail(typed);
      }
      setTimeout(hideDropdown, 150);
    });

    // Commit any half-typed valid email right before parent form submits
    const parentForm = origInput.closest("form");
    if (parentForm) {
      parentForm.addEventListener("submit", () => {
        const typed = typeInput.value.trim();
        if (typed !== "") {
          addEmail(typed);
        }
      });
    }

    // Sync initial value and watch for programmatic modal pre-fills (e.g. modalWoToInput.value = ...)
    function hydrateFromOriginal() {
      const incoming = parseEmails(origInput.value);
      if (incoming.join(", ") !== chips.join(", ")) {
        chips = incoming;
        renderChips();
      }
    }

    hydrateFromOriginal();

    // Intercept JS `.value = ...` setters on the hidden original input (used by Work Orders modal)
    const desc = Object.getOwnPropertyDescriptor(
      HTMLInputElement.prototype,
      "value",
    );
    if (desc && desc.set && desc.get) {
      Object.defineProperty(origInput, "value", {
        get() {
          return desc.get.call(this);
        },
        set(v) {
          desc.set.call(this, v);
          hydrateFromOriginal();
        },
      });
    }
  }

  function escapeHtml(str) {
    return String(str || "")
      .replace(/&/g, "&amp;")
      .replace(/</g, "&lt;")
      .replace(/>/g, "&gt;")
      .replace(/"/g, "&quot;");
  }

  function scanAndAttach(root) {
    injectStyles();
    const inputs = (root || document).querySelectorAll("input");
    inputs.forEach((inp) => {
      if (TARGET_NAMES.has(inp.name)) {
        attachPicker(inp);
      }
    });
  }

  document.addEventListener("DOMContentLoaded", function () {
    loadDirectory().then(() => scanAndAttach(document));
    scanAndAttach(document);
  });
})();
