 
        </section>

        <footer class="footer">
            IT Help Desk Ticketing System
            <span>·</span>
            Support made simple
        </footer>
    </main>
</div>

<dialog id="confirmActionDialog" class="confirm-dialog" aria-labelledby="confirmActionTitle" aria-describedby="confirmActionMessage">
    <form method="dialog" class="form-stack">
        <h2 id="confirmActionTitle">Confirm Action</h2>
        <p id="confirmActionMessage" data-confirm-message></p>
        <div class="form-actions">
            <button class="btn secondary" value="cancel" autofocus>Cancel</button>
            <button class="btn primary" value="confirm">Confirm</button>
        </div>
    </form>
</dialog>

<script src="<?= e(app_url('assets/js/app.js')) ?>"></script>
</body>
</html>
