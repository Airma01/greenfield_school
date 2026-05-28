# 🏫 Greenfield School Management System

A comprehensive web-based school management system for tracking students, teachers, classes, attendance, and academic performance.

## 📋 Table of Contents
- [Overview](#overview)
- [Features](#features)
- [System Requirements](#system-requirements)
- [Installation Guide](#installation-guide)
- [Database Setup](#database-setup)
- [User Roles](#user-roles)
- [Module Documentation](#module-documentation)
- [File Structure](#file-structure)
- [Troubleshooting](#troubleshooting)
- [Security Features](#security-features)
- [API Endpoints](#api-endpoints)
- [Contributing](#contributing)
- [License](#license)

## 🎯 Overview

Greenfield School Management System is a full-featured web application designed to streamline school administration tasks including:
- Student enrollment and management
- Teacher assignment and class scheduling
- Attendance tracking (daily and monthly)
- Academic grade management
- Student promotion between grades
- Document management
- Profile management with photo uploads

## ✨ Features

### 👨‍💼 Admin Features
- **Dashboard** - Overview of school statistics
- **Student Management** - Add, edit, delete students
- **Teacher Management** - Manage teacher profiles and assignments
- **Class Management** - Create and manage classes with streams (Natural/Social)
- **Subject Management** - Define subjects for different grade levels
- **Promotion System** - Automatically promote students to next grade
- **Academic Year Management** - Handle multiple academic years
- **User Authentication** - Manage admin accounts

### 👨‍🏫 Teacher Features
- **Dashboard** - View assigned classes and subjects
- **Monthly Attendance Register** - Mark attendance by month and subject
  - Calendar-style interface
  - Bulk marking (All Present/Absent)
  - Keyboard shortcuts (P, A, L, E)
  - Weekend/holiday handling
  - Remarks for absent/late students
- **Mark Entry** - Enter student marks (Assignment, Midterm, Final)
- **Student View** - View students in assigned classes
- **Profile Management** - Update personal information

### 👨‍🎓 Student Features
- **Dashboard** - View personal information and class details
- **Attendance View** 
  - University transcript-style interface
  - Monthly attendance statistics
  - Subject-wise filtering
  - Printable attendance reports
- **Marks View** 
  - Academic transcript display
  - Semester-wise grade breakdown
  - Class ranking information
  - PDF generation capability
- **Profile Management** - Update profile and upload photos

### 📊 Additional Features
- **File Upload System** - Student documents and profile pictures
- **Search & Filter** - Advanced filtering for students and attendance
- **Export Functionality** - Print and PDF generation
- **Responsive Design** - Mobile-friendly interface
- **Real-time Statistics** - Dynamic attendance counters
- **Keyboard Shortcuts** - Quick data entry

## 💻 System Requirements

### Server Requirements
- **PHP**: Version 7.4 or higher (8.2 recommended)
- **MySQL**: Version 5.7 or higher (MariaDB 10.4+)
- **Web Server**: Apache/Nginx
- **Extensions**: mysqli, gd, fileinfo, zip

### Client Requirements
- **Browser**: Chrome, Firefox, Safari, Edge (latest versions)
- **JavaScript**: Enabled
- **Screen Resolution**: 1024x768 or higher

## 🔧 Installation Guide

### Step 1: Download & Extract
```bash
# Clone or download the project
git clone https://github.com/yourusername/greenfield-school.git
# Or extract the ZIP file to your web server directory