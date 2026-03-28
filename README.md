# 🛍️ E-Commerce Website (Bags & Glasses)

---

## 📌 Overview

A full-stack **E-Commerce Website** built with **Core PHP & MySQL**, supporting product management, user authentication, order processing, email notifications, and online payment via VNPay.

> 🎯 This project demonstrates practical backend development skills, payment integration, and secure configuration management using environment variables.

---

## ✨ Key Features

### 🛒 User Side

* Browse products (bags & glasses)
* Add to cart & checkout
* User registration & login
* Order placement
* VNPay payment integration
* Email confirmation after purchase

### 🔐 Admin Panel

* Product CRUD (Create, Read, Update, Delete)
* Order management
* User management

---

## 🧱 Tech Stack

| Layer      | Technology             |
| ---------- | ---------------------- |
| Backend    | PHP (Core PHP)         |
| Database   | MySQL                  |
| Mail       | PHPMailer (SMTP Gmail) |
| Payment    | VNPay Gateway          |
| Frontend   | HTML, CSS, JavaScript  |
| Dependency | Composer               |

---

## ⚙️ Installation Guide

### 1. Clone repository

```
git clone https://github.com/your-username/your-repo.git
cd your-repo
```

---

### 2. Install dependencies

```
composer install
```

---

### 3. Setup environment

```
cp .env.example .env
```

Update `.env`:

```
DB_HOST=localhost
DB_USER=root
DB_PASS=your_password
DB_NAME=your_database

MAIL_USERNAME=your_email@gmail.com
MAIL_PASSWORD=your_app_password

VNP_TMN_CODE=your_code
VNP_HASH_SECRET=your_secret
VNP_RETURN_URL=http://localhost/payment_return.php
```

---

### 4. Setup database

* Create database in MySQL
* Import `.sql` file

---

### 5. Run project

Using XAMPP / Laragon:

```
http://localhost/project/public
```

---

## 🔐 Security Practices

* Sensitive data stored in `.env`
* Removed hard-coded credentials
* SMTP secured via App Password
* Payment gateway keys hidden
* `.gitignore` prevents secret leaks

---

## 💳 Payment Integration

* Integrated VNPay sandbox environment
* Secure hash validation
* Payment return handling

---

## 📧 Email System

* Implemented using PHPMailer
* SMTP Gmail authentication
* Sends order confirmation emails

---

## 🚀 Highlights (For Recruiters)

* ✔️ Built full-stack PHP application from scratch
* ✔️ Integrated real-world payment gateway (VNPay)
* ✔️ Implemented email notification system
* ✔️ Applied environment-based configuration (.env)
* ✔️ Structured project for scalability and deployment

---

## 📸 Screenshots



---

## 🧠 Future Improvements

* [ ] Apply MVC architecture
* [ ] Use prepared statements (PDO)
* [ ] Add REST API
* [ ] Improve UI/UX (responsive design)
* [ ] Migrate to Laravel framework

---

## 👨‍💻 Author

**Your Name**
📧 [hoainam2611dhn@gmail.com](mailto:hoainam2611dhn@gmail.com)
🔗 GitHub: https://github.com/Hoainam26ll

---

## 📄 License

This project is developed for learning and portfolio purposes.
