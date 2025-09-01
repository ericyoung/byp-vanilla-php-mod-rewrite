# CLAUDE.md

This file provides guidance to Claude Code (claude.ai/code) when working with code in this repository.

## Project Overview

This is a PHP-based web application for managing music industry operations, specifically focused on audio/video production and promotion services. The application handles client companies, artists, tours, production orders, and delivery management with a sophisticated role-based access control system.

## Development Commands

**Testing:**
```bash
# Run all tests
php tests/test_runner.php

# Run specific test
php tests/test_runner.php AddCompanyTest
```

**Development Environment:**
- Runs on MAMP/XAMPP at `http://localhost/byp`
- Development mode enabled with error reporting in `_loader.php`

## Core Architecture

**Structure:**
- `/includes/` - Core application logic, configuration, and shared components
- `/pages/` - Controllers and views organized by feature and user role
- `/assets/` - Static resources (CSS, JS, images, audio files)
- `/tests/` - Custom test suite with BDD-style syntax
- `/uploads/` - File upload directory

**Key Technologies:**
- PHP 8.2+ with MySQL 8.0+ database
- Bootstrap 5.3.3 frontend framework
- Custom test runner with integration testing
- PHPMailer for SMTP functionality

## User Role System

The application implements comprehensive RBAC with 9+ distinct roles:

**Employee Roles (Internal):**
- `superadmin` - Full system access including user impersonation
- `admin` - Administrative access without impersonation
- `executive` - Management-level access
- `accounts` - Client relations and account management
- `audio/video/graphics` - Department-specific view permissions
- `delivery` - Order fulfillment and delivery operations
- `accounting` - Financial operations and invoicing

**Client Roles (External):**
- `client_admin` - Company client administrator
- `client` - Regular client with limited permissions

## Core Business Entities

**Primary Data Models:**
1. **Companies** - Client organizations with multi-tenant data segregation
2. **Artists** - Musicians/performers with tour relationships
3. **Tours** - Concert tours linked to artists and venues
4. **Orders** - Two main types:
   - Audio/Video orders (concert promotions)
   - Static/Motion orders (marketing materials)
5. **Recipients** - Delivery contacts with order fulfillment tracking
6. **Venues** - Concert locations and venue database

## Development Patterns

**Security Implementation:**
- CSRF token validation on all forms (check for `csrf_token` in forms)
- Role-based capability checking before page access
- Prepared statements for SQL injection prevention
- XSS protection with `htmlspecialchars()`

**Database Access:**
- PDO-based database interactions
- Foreign key relationships properly maintained
- Database schema files available for reference

**Testing Framework:**
- Custom test runner with BDD-style assertions
- Integration tests using cURL for HTTP testing
- Database fixtures and cleanup helpers in `tests/helpers.php`
- Session cookie management for authentication testing

## Key Configuration Files

- `/includes/config.php` - Database credentials and base configuration
- `/includes/_loader.php` - Main application loader and routing
- `tests/test_runner.php` - Custom test execution framework

## Development Guidelines

**When adding new features:**
1. Check user role permissions using the capability system
2. Add CSRF tokens to all forms
3. Follow the existing pagination patterns for large datasets
4. Write integration tests for new functionality
5. Use the Bootstrap alert system for user feedback
6. Maintain proper foreign key relationships in database changes