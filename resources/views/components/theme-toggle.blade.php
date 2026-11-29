<button type="button" x-data="themeToggle" @click="toggle()" class="btn btn-ghost btn-icon"
        :aria-label="theme === 'dark' ? 'Chuyển sang giao diện sáng' : 'Chuyển sang giao diện tối'"
        :title="theme === 'dark' ? 'Giao diện sáng' : 'Giao diện tối'">
    <i class="ti" :class="theme === 'dark' ? 'ti-sun' : 'ti-moon'"></i>
</button>
