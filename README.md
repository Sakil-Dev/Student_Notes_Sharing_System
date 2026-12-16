# 📚 Student Notes Sharing System

A web-based academic platform designed to help university students share, browse, upload, and download study materials easily. The system allows students to access academic notes based on their department, course, semester, and other academic information.

---

## 🚀 Key Features

- **User Authentication:** Secure student registration and login using email or student ID.
- **Academic-Based Organization:** Organize study materials according to department, program, semester, course, and section.
- **Notes Sharing:** Upload and share academic materials in PDF and DOC formats.
- **Browse Notes:** Search and filter notes by course, subject, topic, semester, and other academic criteria.
- **Download Management:** Students can download available study materials.
- **My Uploads:** Manage personally uploaded notes.
- **Admin Dashboard:** Manage users and monitor uploaded study materials.
- **Notes Approval System:** Admin can approve, reject, or delete uploaded notes.
- **User Profile Management:** View and update student profile information.
- **Password Recovery:** Reset forgotten passwords through email verification.
- **Remember Me:** Keep users logged in using a remember-me feature.
- **Support System:** Allow students to send messages or inquiries.

---

## 🛠️ Technical Stack

| Technology | Description |
|---|---|
| Frontend | HTML5, CSS3, JavaScript |
| Backend | PHP |
| Database | MySQL / MariaDB |
| Server | Apache (XAMPP) |
| Email Service | PHPMailer with Gmail SMTP |
| Dependency Management | Composer |
| Database Management | phpMyAdmin |
| Code Editor | Visual Studio Code |

---

## 📊 Database Architecture

The application uses a relational database named `student_notes_db`.

The database contains the following primary tables:

| Table Name | Description |
|---|---|
| `users` | Stores student information, login credentials, and academic details. |
| `departments` | Stores university department information. |
| `programs` | Stores academic programs offered by different departments. |
| `academic_terms` | Maintains semester and trimester information. |
| `courses` | Stores course information for academic programs. |
| `topics` | Organizes topics related to academic courses. |
| `notes` | Stores uploaded study material information and file references. |
| `downloads` | Maintains records of downloaded notes. |
| `password_resets` | Handles password reset verification information. |
| `remember_tokens` | Manages persistent login sessions. |
| `support_messages` | Stores student support messages and inquiries. |

**Note:** The database SQL file is not included in this GitHub repository. Users need to create the database and required tables before running the application.

---

## ⚙️ Installation & Setup

### 1. Clone the Repository

```bash
git clone YOUR_GITHUB_REPOSITORY_URL
```

### 2. Move the Project

Move the project folder into your XAMPP `htdocs` directory.

Example:

```text
C:\xampp\htdocs\Student_Notes_Sharing_System
```

### 3. Create the Database

- Start Apache and MySQL from XAMPP.
- Open `http://localhost/phpmyadmin`.
- Create a database named `student_notes_db`.
- Create the required tables according to the database architecture.

### 4. Configure Database Connection

Open `db.php` and configure your local database credentials:

```php
$host = "localhost";
$username = "root";
$password = "";
$database = "student_notes_db";
```

Update the credentials according to your local MySQL configuration.

### 5. Install Dependencies

Open the project directory in the terminal and run:

```bash
composer install
```

### 6. Configure Email Service

Configure Gmail SMTP settings in the appropriate project configuration file to enable password recovery emails.

Use your own Gmail App Password. Do not publish your SMTP credentials on GitHub.

### 7. Run the Application

Open your browser and visit:

```text
http://localhost/Student_Notes_Sharing_System/
```

---

## 🎨 UI/UX Design

The system features a modern **Navy, Blue, and Purple** color theme designed to provide a clean and user-friendly academic experience.

Key interface elements include:

- Modern student dashboard.
- Responsive sidebar navigation.
- Interactive search and filtering options.
- Organized academic notes display.
- User-friendly upload forms.
- Admin management interface.
- Clean registration and login pages.

---

## 📸 Screenshots

Add your actual project screenshots here.

Example:

```markdown
![Login Page](screenshots/login-page.png)

![Registration Page](screenshots/registration.png)

![Student Dashboard](screenshots/dashboard.png)

![Browse Notes](screenshots/browse-notes.png)

![Upload Notes](screenshots/upload-notes.png)

![Admin Panel](screenshots/admin-panel.png)

![Profile Page](screenshots/profile.png)
```

---

## 📄 License

This project is distributed under the **MIT License**. See the `LICENSE` file for more information.

---

**Developed with ❤️ to make academic resource sharing easier.**

If you find this project useful, please consider giving it a ⭐ on GitHub!
