# Seamless Lease Working Copy Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Let authorized staff download and print a current-data unissued lease working copy despite missing contract information, without weakening formal issuance.

**Architecture:** A separate working-copy service maps selected tenant/assignment data into a temporary checksum-pinned v04 DOCX, blanks unavailable placeholders and reports advisory gaps. The existing persisted contract and approval path is unchanged.

**Tech Stack:** PHP 7.4 syntax, Laravel 8.83, Blade/Tailwind 3, native ZIP/DOM, disposable SQLite tests.

**Spec:** `docs/superpowers/specs/2026-11-27-seamless-lease-working-copy.md`.

## Global constraints

- No live database read, migration, reset or data change during implementation and testing.
- Preserve official v04 source, issued originals, approved assessments, roles and legal gates.
- Use only fictional test/browser data and private temporary output.

## Tasks

- [x] Add failing renderer tests for blank nullable placeholders, unsupported civil status, actual zero, malformed supplied values and unchanged legal/template structure.
- [x] Add a focused working-copy mapper/service with advisory labels, explicit assignment scope, source checksum check, private temporary DOCX/PDF output and audit event.
- [x] Add Form Request, authorized GET/POST routes and a responsive selection/warning page with optional links, accessible labels and duplicate-submit recovery.
- [x] Add disposable feature tests for sparse/complete data, no dates/rent, two stalls, later regeneration, download/print, unauthorized and corrupt-source behavior. The converter-unavailable path is verified; actual PDF and physical printing remain operator checks.
- [x] Run affected and full regression suites, compatibility scans, browser/document checks; update project memory, handoff and user-manual exports. Word rendering was attempted and remains unavailable on this host.
