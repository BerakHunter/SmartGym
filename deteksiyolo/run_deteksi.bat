@echo off
REM ============================================================
REM  Menjalankan program deteksi Smart Gym (versi produksi)
REM  Otomatis berjalan ulang 10 detik setelah berhenti/galat.
REM  Dipanggil oleh Task Scheduler saat komputer menyala.
REM ============================================================
cd /d "%~dp0"
call venv\Scripts\activate.bat
:ulang
echo [%date% %time%] Memulai deteksi... >> logs\run.log
python deteksi.py config.json
echo [%date% %time%] Deteksi berhenti (kode %errorlevel%), mulai ulang 10 detik lagi >> logs\run.log
timeout /t 10 /nobreak > nul
goto ulang
