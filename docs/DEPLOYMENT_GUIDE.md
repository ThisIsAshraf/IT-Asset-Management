# NSG IT Asset Management System — Production Deployment Guide

This guide covers complete deployment instructions for **AlmaLinux 9 / Rocky Linux 9 / RHEL 9** and **Ubuntu LTS (22.04 / 24.04)** using Nginx, PHP-FPM, and MariaDB.

---

## 1. System Specifications & Layout

- **Application Path:** `/var/www/nsg_asset`
- **Web Document Root:** `/var/www/nsg_asset/public`
- **Web Server:** Nginx
- **PHP Engine:** PHP 8.2 or 8.3 FPM
- **Database:** MariaDB 10.11+ or MySQL 8.0+
- **Dependencies:** Composer with `phpoffice/phpspreadsheet` and `vlucas/phpdotenv`

---

## 2. Server Preparation & Package Installation

### Option A: AlmaLinux 9 / Rocky Linux 9 / RHEL 9

```bash
# 1. Update and enable EPEL + Remi repositories
sudo dnf update -y
sudo dnf install -y epel-release
sudo dnf install -y [https://rpms.remirepo.net/enterprise/remi-release-9.rpm](https://rpms.remirepo.net/enterprise/remi-release-9.rpm)
sudo dnf module reset php -y
sudo dnf module enable php:remi-8.2 -y

# 2. Install Nginx, MariaDB, PHP 8.2, and required extensions
sudo dnf install -y nginx mariadb-server mariadb git unzip zip tar policycoreutils-python-utils
sudo dnf install -y php-fpm php-cli php-mysqlnd php-pdo php-mbstring php-xml \
                    php-gd php-zip php-intl php-bcmath php-curl php-opcache

# 3. Start and enable system services
sudo systemctl enable --now mariadb
sudo systemctl enable --now php-fpm
sudo systemctl enable --now nginx
```
