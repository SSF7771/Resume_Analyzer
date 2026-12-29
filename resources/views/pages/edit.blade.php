@extends('layouts.app')
@section('title', 'Edit Resume — Roaster')
@section('page', 'edit')

@section('body')
    <div class="min-h-screen flex bg-[var(--background)]">
        <div class="no-print">@include('components.layout.Sidebar')</div>
        <main class="flex-1 min-w-0 px-4 sm:px-6 md:px-8 py-6 max-w-[1600px] mx-auto w-full">
            <div class="no-print">@include('components.layout.Topbar')</div>

            <div id="editor-page" class="page-enter">
                <!-- Loading placeholder -->
                <div class="space-y-4 animate-pulse">
                    <div class="h-12 w-1/3 bg-[var(--surface-2)] rounded-2xl"></div>
                    <div class="h-64 w-full bg-[var(--surface-2)] rounded-3xl"></div>
                </div>
            </div>
        </main>
    </div>
    @include('components.layout.CommandPalette')
@endsection

@push('scripts')
    <script>
        document.addEventListener("DOMContentLoaded", function () {
            const $ = Roaster.$;
            const $$ = Roaster.$$;
            const esc = Roaster.esc;
            const icon = Roaster.icon;
            const card = Roaster.card;
            const drawIcons = Roaster.drawIcons;

            const empty = Roaster.empty.bind(Roaster);
            const badge = Roaster.badge.bind(Roaster);
            const pageHeader = Roaster.pageHeader.bind(Roaster);
            const toast = Roaster.toast.bind(Roaster);
            const api = Roaster.api.bind(Roaster);

            function getPageId() {
                return decodeURIComponent(location.pathname.split("/")[2] || "");
            }

            let resumeData = null;
            let activeVersion = null;
            let currentSections = null;
            let isSaving = false;

            async function renderEditor() {
                const root = $("#editor-page");
                if (!root) return;
                const id = getPageId();

                try {
                    const d = await api("/resumes/" + encodeURIComponent(id));
                    resumeData = d.resume || (d.data && d.data.resume) || d;
                    const versions = d.versions || (d.data && d.data.versions) || [];
                    const activeId = resumeData.current_version_id || (versions[versions.length - 1] && versions[versions.length - 1].id);

                    activeVersion = versions.find(v => String(v.id) === String(activeId)) || versions[versions.length - 1];
                    currentSections = JSON.parse(JSON.stringify(activeVersion?.parsed_sections || {}));

                    // Ensure minimum default structure
                    if (!currentSections.basics) currentSections.basics = {};
                    if (!Array.isArray(currentSections.experience)) currentSections.experience = [];
                    if (!Array.isArray(currentSections.education)) currentSections.education = [];
                    if (!Array.isArray(currentSections.skills)) currentSections.skills = [];
                    if (!Array.isArray(currentSections.certifications)) currentSections.certifications = [];

                    draw();
                } catch (e) {
                    root.innerHTML = empty("file-text", "Couldn't load resume editor", e.message);
                    drawIcons();
                }
            }

            function draw() {
                const root = $("#editor-page");
                const id = getPageId();
                const b = currentSections.basics || {};

                root.innerHTML =
                    pageHeader(
                        "Editor — " + (resumeData.title || "Resume"),
                        "Click and edit any text directly on the canvas. Changes can be saved in-place and re-analyzed instantly.",
                        `<div class="flex items-center gap-2">
                                        <a href="/resumes/${encodeURIComponent(id)}" class="roaster-secondary-button inline-flex items-center gap-2 h-10 px-4 rounded-xl text-sm font-semibold">
                                            ${icon("arrow-left")} Back
                                        </a>
                                        <a href="/resumes/${encodeURIComponent(id)}/export" class="roaster-secondary-button inline-flex items-center gap-2 h-10 px-4 rounded-xl text-sm font-semibold">
                                            ${icon("download")} Export
                                        </a>
                                    </div>`
                    ) +
                    card(`
                                    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
                                        <div class="flex items-center gap-3">
                                            <span class="icon-tile h-11 w-11 rounded-2xl bg-[var(--surface-2)] flex items-center justify-center">${icon("edit-3", "w-5 h-5")}</span>
                                            <div>
                                                <div class="font-display text-base font-bold flex items-center gap-2">
                                                    Editing: ${esc(activeVersion?.label || "V1")}
                                                    ${badge("Live Canvas", "accent")}
                                                </div>
                                                <div class="text-sm text-[var(--ink-muted)] mt-0.5">Click into any field below to update details</div>
                                            </div>
                                        </div>
                                        <div class="flex items-center gap-2 flex-wrap">
                                            <button id="save-btn" class="roaster-secondary-button h-11 px-5 rounded-2xl text-sm font-semibold flex items-center gap-2 shadow-sm">
                                                ${icon("save")} Save edits
                                            </button>
                                            <button id="analyze-now-btn" class="roaster-primary-button h-11 px-6 rounded-2xl text-sm font-semibold flex items-center gap-2 shadow-md">
                                                ${icon("sparkles")} Analyze with AI
                                            </button>
                                        </div>
                                    </div>
                                `) +
                    `
                                <div class="mt-6 rounded-[28px] bg-[var(--surface-2)] border border-[var(--border)] p-3 sm:p-8">
                                    <div class="flex items-center justify-between px-2 pb-3 text-[11px] font-bold uppercase tracking-wider text-[var(--muted-foreground)]">
                                        <span class="flex items-center gap-1.5">${icon("sparkles", "w-3.5 h-3.5")} Interactive Canvas</span>
                                        <span class="text-xs text-[var(--muted-foreground)]">Click text to edit</span>
                                    </div>
                                    <div class="export-paper mx-auto max-w-[860px] rounded-xl bg-white shadow-hover p-6 sm:p-12 text-[#111827]">
                                        <div id="editable-canvas" class="max-w-[780px] mx-auto space-y-6">
                                            <!-- BASICS -->
                                            <div class="border-b border-gray-200 pb-5">
                                                <div contenteditable="true" data-bind="basics.name" class="outline-none hover:bg-amber-50 focus:bg-amber-50 rounded px-1 text-3xl sm:text-4xl font-bold tracking-tight text-gray-900" placeholder="Your Full Name">${esc(b.name || "Your Name")}</div>
                                                <div contenteditable="true" data-bind="basics.title" class="outline-none hover:bg-amber-50 focus:bg-amber-50 rounded px-1 text-base sm:text-lg text-[#3f5a7a] font-medium mt-1" placeholder="Professional Headline">${esc(b.title || "Professional Title")}</div>
                                                <div class="flex flex-wrap gap-2 text-xs sm:text-sm text-gray-500 mt-2 px-1">
                                                    <span contenteditable="true" data-bind="basics.email" class="outline-none hover:bg-amber-50 focus:bg-amber-50 rounded" placeholder="email@example.com">${esc(b.email || "email@example.com")}</span> · 
                                                    <span contenteditable="true" data-bind="basics.phone" class="outline-none hover:bg-amber-50 focus:bg-amber-50 rounded" placeholder="Phone number">${esc(b.phone || "Phone")}</span> · 
                                                    <span contenteditable="true" data-bind="basics.location" class="outline-none hover:bg-amber-50 focus:bg-amber-50 rounded" placeholder="Location">${esc(b.location || "Location")}</span>
                                                </div>
                                            </div>

                                            <!-- SUMMARY -->
                                            <section>
                                                <h2 class="text-xs sm:text-sm font-bold uppercase tracking-wider border-b border-gray-300 pb-1 text-gray-700">Summary</h2>
                                                <div contenteditable="true" data-bind="summary" class="outline-none hover:bg-amber-50 focus:bg-amber-50 rounded p-1.5 text-xs sm:text-sm text-gray-800 leading-relaxed mt-2" placeholder="Write a brief professional summary...">${esc(currentSections.summary || "Click to add summary...")}</div>
                                            </section>

                                            <!-- EXPERIENCE -->
                                            <section>
                                                <div class="flex items-center justify-between border-b border-gray-300 pb-1">
                                                    <h2 class="text-xs sm:text-sm font-bold uppercase tracking-wider text-gray-700">Experience</h2>
                                                    <button type="button" id="add-exp-btn" class="no-print text-xs font-semibold text-[#3f5a7a] hover:underline flex items-center gap-1">
                                                        ${icon("plus", "w-3.5 h-3.5")} Add Position
                                                    </button>
                                                </div>
                                                <div id="experience-list" class="mt-4 space-y-5">
                                                    ${renderExperienceItems(currentSections.experience)}
                                                </div>
                                            </section>

                                            <!-- EDUCATION -->
                                            <section>
                                                <div class="flex items-center justify-between border-b border-gray-300 pb-1">
                                                    <h2 class="text-xs sm:text-sm font-bold uppercase tracking-wider text-gray-700">Education</h2>
                                                    <button type="button" id="add-edu-btn" class="no-print text-xs font-semibold text-[#3f5a7a] hover:underline flex items-center gap-1">
                                                        ${icon("plus", "w-3.5 h-3.5")} Add Education
                                                    </button>
                                                </div>
                                                <div id="education-list" class="mt-3 space-y-3">
                                                    ${renderEducationItems(currentSections.education)}
                                                </div>
                                            </section>

                                            <!-- SKILLS -->
                                            <section>
                                                <h2 class="text-xs sm:text-sm font-bold uppercase tracking-wider border-b border-gray-300 pb-1 text-gray-700">Skills (Comma-separated)</h2>
                                                <div contenteditable="true" id="skills-input" class="outline-none hover:bg-amber-50 focus:bg-amber-50 rounded p-1.5 text-xs sm:text-sm text-gray-800 mt-2">
                                                    ${esc((currentSections.skills || []).join(", "))}
                                                </div>
                                            </section>

                                            <!-- CERTIFICATIONS -->
                                            <section>
                                                <div class="flex items-center justify-between border-b border-gray-300 pb-1">
                                                    <h2 class="text-xs sm:text-sm font-bold uppercase tracking-wider text-gray-700">Certifications</h2>
                                                    <button type="button" id="add-cert-btn" class="no-print text-xs font-semibold text-[#3f5a7a] hover:underline flex items-center gap-1">
                                                        ${icon("plus", "w-3.5 h-3.5")} Add Certificate
                                                    </button>
                                                </div>
                                                <div id="certifications-list" class="mt-3 space-y-2">
                                                    ${renderCertificationItems(currentSections.certifications)}
                                                </div>
                                            </section>
                                        </div>
                                    </div>
                                </div>
                            `;

                drawIcons();
                bindEditorEvents();
            }

            function renderExperienceItems(exps) {
                if (!exps.length) return `<div class="text-xs text-gray-400 italic">No experience added yet. Click "+ Add Position" above.</div>`;
                return exps.map((e, expIdx) => `
                                <div class="exp-item relative group/item p-2 rounded-lg border border-transparent hover:border-gray-200 transition-all" data-exp-idx="${expIdx}">
                                    <button type="button" class="no-print delete-exp-btn absolute top-2 right-2 text-gray-400 hover:text-red-600 opacity-0 group-hover/item:opacity-100 transition-opacity" data-idx="${expIdx}" title="Remove job">
                                        ${icon("trash-2", "w-3.5 h-3.5")}
                                    </button>
                                    <div class="flex flex-col sm:flex-row sm:items-baseline sm:justify-between">
                                        <div contenteditable="true" class="exp-role font-semibold text-xs sm:text-sm text-gray-900 outline-none hover:bg-amber-50 focus:bg-amber-50 rounded px-1" placeholder="Job Title">${esc(e.role || "")}</div>
                                        <div contenteditable="true" class="exp-period text-[11px] sm:text-xs text-gray-500 outline-none hover:bg-amber-50 focus:bg-amber-50 rounded px-1" placeholder="e.g. Jan 2021 — Jul 2023">${esc(e.period || "")}</div>
                                    </div>
                                    <div class="flex items-center gap-2 text-xs text-gray-600 mt-0.5">
                                        <span contenteditable="true" class="exp-company font-medium outline-none hover:bg-amber-50 focus:bg-amber-50 rounded px-1" placeholder="Company Name">${esc(e.company || "")}</span>
                                        <span>·</span>
                                        <span contenteditable="true" class="exp-location outline-none hover:bg-amber-50 focus:bg-amber-50 rounded px-1" placeholder="Location">${esc(e.location || "")}</span>
                                    </div>

                                    <!-- Bullets -->
                                    <ul class="exp-bullets-list list-disc ml-5 mt-2 text-xs sm:text-sm text-gray-800 space-y-1">
                                        ${(e.bullet_points || e.bullets || []).map((b, bIdx) => `
                                            <li class="group/bullet relative pr-6">
                                                <span contenteditable="true" class="bullet-text outline-none hover:bg-amber-50 focus:bg-amber-50 rounded px-1 inline-block w-full">${esc(b)}</span>
                                                <button type="button" class="no-print delete-bullet-btn absolute right-0 top-0 text-gray-300 hover:text-red-500 opacity-0 group-hover/bullet:opacity-100" data-parent-exp-idx="${expIdx}" data-bullet-idx="${bIdx}" title="Delete bullet">×</button>
                                            </li>
                                        `).join("")}
                                    </ul>
                                    <button type="button" class="no-print add-bullet-btn text-[11px] font-medium text-[#3f5a7a] hover:underline mt-2 inline-flex items-center gap-1" data-parent-exp-idx="${expIdx}">
                                        ${icon("plus", "w-3 h-3")} Add Bullet
                                    </button>
                                </div>
                            `).join("");
            }

            function renderEducationItems(edus) {
                if (!edus.length) return `<div class="text-xs text-gray-400 italic">No education added yet.</div>`;
                return edus.map((edu, eduIdx) => `
                                <div class="relative group/item flex items-baseline justify-between p-1.5 rounded border border-transparent hover:border-gray-200" data-edu-idx="${eduIdx}">
                                    <div class="text-xs sm:text-sm text-gray-800 space-x-1">
                                        <span contenteditable="true" class="edu-degree font-semibold outline-none hover:bg-amber-50 focus:bg-amber-50 rounded px-1">${esc(edu.degree || "Degree")}</span>
                                        <span>·</span>
                                        <span contenteditable="true" class="edu-school outline-none hover:bg-amber-50 focus:bg-amber-50 rounded px-1">${esc(edu.school || "School / University")}</span>
                                    </div>
                                    <div class="flex items-center gap-2">
                                        <span contenteditable="true" class="edu-period text-xs text-gray-500 outline-none hover:bg-amber-50 focus:bg-amber-50 rounded px-1">${esc(edu.period || "Year")}</span>
                                        <button type="button" class="no-print delete-edu-btn text-gray-400 hover:text-red-500 opacity-0 group-hover/item:opacity-100" data-idx="${eduIdx}">×</button>
                                    </div>
                                </div>
                            `).join("");
            }

            function renderCertificationItems(certs) {
                if (!certs.length) return `<div class="text-xs text-gray-400 italic">No certifications added.</div>`;
                return certs.map((c, cIdx) => `
                                <div class="relative group/item flex items-baseline justify-between p-1.5 rounded border border-transparent hover:border-gray-200" data-cert-idx="${cIdx}">
                                    <div class="text-xs sm:text-sm text-gray-800 space-x-1">
                                        <span contenteditable="true" class="cert-name font-semibold outline-none hover:bg-amber-50 focus:bg-amber-50 rounded px-1">${esc(c.name || "Certificate Name")}</span>
                                        <span>·</span>
                                        <span contenteditable="true" class="cert-issuer text-gray-600 outline-none hover:bg-amber-50 focus:bg-amber-50 rounded px-1">${esc(c.issuer || "Issuer")}</span>
                                    </div>
                                    <button type="button" class="no-print delete-cert-btn text-gray-400 hover:text-red-500 opacity-0 group-hover/item:opacity-100" data-idx="${cIdx}">×</button>
                                </div>
                            `).join("");
            }

            // Harvest the DOM contenteditable elements into currentSections
            function collectSectionsFromDOM() {
                // Basics & Summary
                $$("[data-bind]").forEach(el => {
                    const path = el.dataset.bind;
                    const val = el.innerText.trim();
                    if (path.startsWith("basics.")) {
                        const key = path.split(".")[1];
                        currentSections.basics[key] = val;
                    } else if (path === "summary") {
                        currentSections.summary = val;
                    }
                });

                // Experience
                const exps = [];
                $$("#experience-list [data-exp-idx]").forEach(item => {
                    const role = item.querySelector(".exp-role")?.innerText.trim() || "";
                    const period = item.querySelector(".exp-period")?.innerText.trim() || "";
                    const company = item.querySelector(".exp-company")?.innerText.trim() || "";
                    const location = item.querySelector(".exp-location")?.innerText.trim() || "";

                    const bullets = [];
                    item.querySelectorAll(".bullet-text").forEach(bEl => {
                        const t = bEl.innerText.trim();
                        if (t) bullets.push(t);
                    });

                    // Ignore completely blank ghost rows
                    if (role || company || period || bullets.length > 0)
                        exps.push({ role, period, company, location, bullet_points: bullets });

                });
                currentSections.experience = exps;

                // Education
                const edus = [];
                $$("#education-list [data-edu-idx]").forEach(item => {
                    const degree = item.querySelector(".edu-degree")?.innerText.trim() || "";
                    const school = item.querySelector(".edu-school")?.innerText.trim() || "";
                    const period = item.querySelector(".edu-period")?.innerText.trim() || "";
                    edus.push({ degree, school, period });
                });
                currentSections.education = edus;

                // Skills
                const skillsText = $("#skills-input")?.innerText.trim() || "";
                currentSections.skills = skillsText ? skillsText.split(",").map(s => s.trim()).filter(Boolean) : [];

                // Certifications
                const certs = [];
                $$("#certifications-list [data-cert-idx]").forEach(item => {
                    const name = item.querySelector(".cert-name")?.innerText.trim() || "";
                    const issuer = item.querySelector(".cert-issuer")?.innerText.trim() || "";
                    certs.push({ name, issuer });
                });
                currentSections.certifications = certs;

                return currentSections;
            }

            async function saveChanges(silent = false) {
                if (isSaving) return;
                isSaving = true;
                const saveBtn = $("#save-btn");
                if (saveBtn) {
                    saveBtn.disabled = true;
                    saveBtn.innerHTML = `${icon("loader-2", "w-4 h-4 animate-spin")} Saving...`;
                }

                collectSectionsFromDOM();

                try {
                    const res = await api(`/resumes/${encodeURIComponent(resumeData.id)}/versions/${encodeURIComponent(activeVersion.id)}`, {
                        method: "PUT",
                        body: {
                            parsed_sections: currentSections
                        }
                    });

                    if (res && res.version) {
                        activeVersion = res.version;
                    }
                    if (!silent) toast("Saved", "Resume details updated in-place", "success");
                } catch (e) {
                    toast("Failed to save", e.message, "error");
                } finally {
                    isSaving = false;
                    if (saveBtn) {
                        saveBtn.disabled = false;
                        saveBtn.innerHTML = `${icon("save")} Save edits`;
                        drawIcons();
                    }
                }
            }

            function bindEditorEvents() {
                // Save button
                $("#save-btn")?.addEventListener("click", () => saveChanges(false));

                // Analyze button: Saves changes first, then calls analyze
                $("#analyze-now-btn")?.addEventListener("click", async () => {
                    const btn = $("#analyze-now-btn");
                    if (btn) {
                        btn.onclick = () => {
                            location.href = `/resumes/${encodeURIComponent(resumeData.id)}`;
                        };
                    }
                });

                // Add Position
                const addExpBtn = $("#add-exp-btn");
                if (addExpBtn) {
                    addExpBtn.onclick = () => {
                        collectSectionsFromDOM();
                        currentSections.experience.unshift({
                            role: "New Role",
                            company: "Company Name",
                            location: "City, State",
                            period: "2024 — Present",
                            bullet_points: ["Contributed to team goals and shipped key projects."]
                        });
                        draw();
                    };
                }

                // Add Education
                const addEduBtn = $("#add-edu-btn");
                if (addEduBtn) {
                    addEduBtn.onclick = () => {
                        collectSectionsFromDOM();
                        currentSections.education.push({
                            degree: "Bachelor of Science",
                            school: "University Name",
                            period: "2020 — 2024"
                        });
                        draw();
                    };
                }

                // Add Certification
                const addCertBtn = $("#add-cert-btn");
                if (addCertBtn) {
                    addCertBtn.onclick = () => {
                        collectSectionsFromDOM();
                        currentSections.certifications.push({
                            name: "Certified Professional",
                            issuer: "Organization"
                        });
                        draw();
                    };
                }

                // Add Bullet
                $$(".add-bullet-btn").forEach(btn => {
                    btn.onclick = () => {
                        const expIdx = parseInt(btn.dataset.parentExpIdx, 10);
                        collectSectionsFromDOM();
                        if (currentSections.experience[expIdx]) {
                            if (!currentSections.experience[expIdx].bullet_points) {
                                currentSections.experience[expIdx].bullet_points = [];
                            }
                            currentSections.experience[expIdx].bullet_points.push("New responsibility or achievement...");
                            draw();
                        }
                    };
                });

                // Delete Bullet
                $$(".delete-bullet-btn").forEach(btn => {
                    btn.onclick = () => {
                        const expIdx = parseInt(btn.dataset.parentExpIdx, 10);
                        const bIdx = parseInt(btn.dataset.bulletIdx, 10);
                        collectSectionsFromDOM();
                        if (currentSections.experience[expIdx]?.bullet_points) {
                            currentSections.experience[expIdx].bullet_points.splice(bIdx, 1);
                            draw();
                        }
                    };
                });

                // Delete Experience
                $$(".delete-exp-btn").forEach(btn => {
                    btn.onclick = () => {
                        const idx = parseInt(btn.dataset.idx, 10);
                        collectSectionsFromDOM();
                        currentSections.experience.splice(idx, 1);
                        draw();
                    };
                });

                // Delete Education
                $$(".delete-edu-btn").forEach(btn => {
                    btn.onclick = () => {
                        const idx = parseInt(btn.dataset.idx, 10);
                        collectSectionsFromDOM();
                        currentSections.education.splice(idx, 1);
                        draw();
                    };
                });

                // Delete Certification
                $$(".delete-cert-btn").forEach(btn => {
                    btn.onclick = () => {
                        const idx = parseInt(btn.dataset.idx, 10);
                        collectSectionsFromDOM();
                        currentSections.certifications.splice(idx, 1);
                        draw();
                    };
                });
            }

            renderEditor();
        });
    </script>
@endpush