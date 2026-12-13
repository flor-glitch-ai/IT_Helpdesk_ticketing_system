"""Run interactively in Ubuntu WSL. Never accept credentials on the command line."""
import getpass
import os
from pathlib import Path
import re
import secrets
import subprocess
import sys

if sys.platform != "linux" or not sys.stdin.isatty() or os.getuid() == 0:
    sys.exit("Run as your normal user in an interactive Ubuntu WSL terminal.")
os.umask(0o077)
home = Path.home()


def ask(label, pattern):
    value = getpass.getpass(label + " (hidden): ").strip()
    if not re.fullmatch(pattern, value):
        sys.exit("Invalid format. No file written.")
    return value


if sys.argv[1:] == ["db"]:
    target = home / ".helpdesk-otp-test.cnf"
    if target.exists():
        sys.exit("Existing configuration preserved.")
    # Read only the VM host constant. No application database connection.
    host = subprocess.check_output(
        ["php", "-r", 'require "config/database.php"; echo DB_HOST;'],
        cwd=Path(__file__).resolve().parents[1], text=True
    ).strip()
    if not re.fullmatch(r"[A-Za-z0-9.-]+", host):
        sys.exit("Check the VM host configuration.")
    password = ask("VM test account password", r"[A-Za-z0-9!@%+-]{24,64}")
    with target.open("x") as out:
        out.write(f'[client]\nhost={host}\nuser=hd_otp_lab\npassword="{password}"\nssl-mode=REQUIRED\n')
elif sys.argv[1:] == ["mail"]:
    target = home / ".helpdesk-otp-lab.conf"
    if target.exists():
        sys.exit("Existing configuration preserved.")
    address = r"[A-Za-z0-9._+-]+@[A-Za-z0-9.-]+\.[A-Za-z]{2,}"
    sender = ask("Gmail sender", address)
    recipient = ask("Controlled test recipient", address)
    password = ask("Google App Password", r"[a-zA-Z ]{16,19}").replace(" ", "")
    if len(password) != 16:
        sys.exit("Expected 16 letters.")
    with target.open("x") as out:
        out.write(f'SetEnv HELPDESK_SMTP_USER "{sender}"\n')
        out.write(f'SetEnv HELPDESK_SMTP_PASSWORD "{password}"\n')
        out.write(f'SetEnv HELPDESK_OTP_KEY "{secrets.token_hex(32)}"\n')
        out.write(f'SetEnv HELPDESK_LAB_RECIPIENT "{recipient}"\n')
else:
    sys.exit("Choose db or mail.")
print("Private lab configuration created with owner-only permissions.")
