<script setup>
import { ref, computed } from 'vue';
import { Link, usePage } from '@inertiajs/vue3';
import { HomeIcon, UserGroupIcon, AcademicCapIcon, Cog6ToothIcon, BriefcaseIcon, CalendarIcon, ClipboardDocumentListIcon, CloudArrowDownIcon, DocumentChartBarIcon, PresentationChartBarIcon } from '@heroicons/vue/24/outline';

const showingNavigationDropdown = ref(false);
const showingUserDropdown = ref(false);
const user = usePage().props.auth?.user || { name: 'Principal' };
const isAdmin = computed(() => user?.role === 'admin');

const navItems = computed(() => {
    const items = [
        { name: 'Dashboard', route: 'dashboard', icon: HomeIcon },
        { name: 'Students', route: 'students.index', icon: UserGroupIcon },
        { name: 'Teachers', route: 'teachers.index', icon: AcademicCapIcon },
        { name: 'Exams & Results', route: 'exams.index', icon: DocumentChartBarIcon },
        { name: 'Workload / Allocations', route: 'allocations.index', icon: BriefcaseIcon },
        { name: 'Timetable', route: 'timetable.index', icon: CalendarIcon },
    ];

    // Admin-only items
    if (isAdmin.value) {
        items.push(
            { name: 'Academic Year', route: 'academic-years.index', icon: ClipboardDocumentListIcon },
            { name: 'Google Sheets', route: 'google-sheets.index', icon: CloudArrowDownIcon },
            { name: 'Result Analysis', route: 'result-analysis.index', icon: PresentationChartBarIcon },
            { name: 'Settings', route: 'settings.edit', icon: Cog6ToothIcon },
        );
    }

    return items;
});

const schoolName = usePage().props.app_settings?.school_name || 'AM/Rajagalathanna MV';
const schoolLogo = usePage().props.app_settings?.school_logo;
const sidebarDisplayMode = usePage().props.app_settings?.sidebar_display_mode || 'logo'; // 'logo' or 'name'

const flash = computed(() => usePage().props.flash);
</script>

<template>
    <div class="min-h-screen bg-gray-100 flex">
        <!-- Sidebar -->
        <aside class="fixed inset-y-0 left-0 w-64 bg-[#2c5f2d] text-white transition-transform duration-300 transform md:translate-x-0 z-40 shadow-2xl flex flex-col"
             :class="showingNavigationDropdown ? 'translate-x-0' : '-translate-x-full md:translate-x-0'">

            <!-- Logo Area -->
            <div class="flex items-center justify-center min-h-[5rem] py-4 bg-[#1e4420]/50 border-b border-[#3a7a3b]/30 backdrop-blur-sm px-3 text-center transition-all duration-300">
                <div class="flex flex-col items-center w-full">
                    <!-- Display Logo if mode is 'logo' and logo exists -->
                    <template v-if="sidebarDisplayMode === 'logo' && schoolLogo">
                        <img :src="`/local-image/${schoolLogo.replace('storage/', '')}`" class="h-14 w-auto object-contain drop-shadow-md transition-all duration-300 hover:scale-105" alt="School Logo" />
                        <p class="text-[0.65rem] uppercase tracking-widest mt-2 font-semibold text-green-100 opacity-80">{{ schoolName }}</p>
                    </template>
                    
                    <!-- Display Name if mode is 'name' OR if mode is 'logo' but no logo exists -->
                    <span v-if="sidebarDisplayMode === 'name' || (sidebarDisplayMode === 'logo' && !schoolLogo)" class="text-sm md:text-base font-bold tracking-wide uppercase font-sans leading-normal break-words w-full px-1 text-white/90">
                        {{ schoolName }}
                    </span>
                    
                    <span class="text-[10px] text-green-200 mt-1 uppercase tracking-widest font-medium opacity-80">Management System</span>
                </div>
            </div>

            <!-- Navigation Links -->
            <nav class="mt-5 px-2 space-y-2 flex-1 overflow-y-auto">
                <Link v-for="item in navItems" :key="item.name" :href="route(item.route)"
                    :class="[
                        route().current(item.route + '*')
                            ? 'bg-white text-[#2c5f2d] font-bold shadow-lg scale-105'
                            : 'text-green-100 hover:bg-white/10 hover:text-white hover:translate-x-2',
                        'group flex items-center px-4 py-3 text-sm font-medium rounded-xl transition-all duration-300 ease-in-out cursor-pointer'
                    ]"
                >
                    <component :is="item.icon" 
                        :class="[
                            route().current(item.route + '*') ? 'text-[#2c5f2d]' : 'text-green-200 group-hover:text-white',
                            'mr-3 flex-shrink-0 h-6 w-6 transition-colors duration-300'
                        ]" 
                    />
                    {{ item.name }}
                </Link>
            </nav>
            
            <!-- Bottom Info -->
            <!-- Bottom Info Removed as per request to fix overlap -->
        </aside>

        <!-- Main Content Wrapper -->
        <div class="flex-1 flex flex-col md:pl-64 transition-all duration-300 min-h-screen">
            
            <!-- Top Navigation Bar -->
            <header class="bg-white/80 backdrop-blur-md shadow-sm h-20 flex justify-between items-center px-8 z-30 sticky top-0 border-b border-gray-100">
                <!-- Mobile Menu Button -->
                <div class="flex items-center">
                    <button @click="showingNavigationDropdown = !showingNavigationDropdown" class="md:hidden text-gray-500 hover:text-[#2c5f2d] focus:outline-none transition-colors duration-200 p-2 rounded-md hover:bg-green-50">
                        <svg class="h-6 w-6" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                           <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16"/>
                        </svg>
                    </button>
                    
                    <!-- Page Title -->
                    <h2 class="ml-4 md:ml-0 text-2xl font-bold text-gray-800 leading-tight">
                        <slot name="header" />
                    </h2>
                </div>
                
                <!-- Right Side: User Dropdown -->
                <div class="flex items-center gap-4">
                    <div class="relative">
                        <div class="flex items-center cursor-pointer p-1 rounded-full hover:bg-gray-50 transition-colors duration-200 pr-2" @click="showingUserDropdown = !showingUserDropdown">
                            <div class="text-right mr-3 hidden sm:block">
                                <div class="text-sm font-bold text-gray-800">{{ user.name }}</div>
                                <div class="text-xs text-gray-500 capitalize">{{ user.role || 'Administrator' }}</div>
                            </div>
                            
                            <div class="h-10 w-10 rounded-full bg-gradient-to-br from-[#2c5f2d] to-[#1e4420] text-white flex items-center justify-center font-bold text-lg shadow-md border-2 border-green-100 ring-2 ring-transparent hover:ring-green-100 transition-all duration-200">
                                {{ user.name.charAt(0).toUpperCase() }}
                            </div>
                        </div>

                        <!-- Dropdown Menu -->
                        <div v-show="showingUserDropdown" 
                             @click="showingUserDropdown = false" 
                             class="fixed inset-0 z-10 w-full h-full" style="cursor: default;"></div>
                             
                        <div v-show="showingUserDropdown" class="absolute right-0 mt-2 w-56 bg-white rounded-xl shadow-2xl overflow-hidden z-20 border border-gray-100 py-1 origin-top-right transition-all duration-200">
                            <div class="px-4 py-3 border-b border-gray-50 bg-gray-50/50">
                                <p class="text-sm text-gray-500">Signed in as</p>
                                <p class="text-sm font-bold text-gray-900 truncate">{{ user.email }}</p>
                            </div>
                            
                            <Link :href="route('profile.edit')" class="block px-4 py-2.5 text-sm text-gray-700 hover:bg-green-50 hover:text-[#2c5f2d] transition-colors duration-150 flex items-center">
                                My Profile
                            </Link>

                            <div class="border-t border-gray-100 my-1"></div>
                            
                            <!-- Logout Button -->
                            <Link :href="route('logout')" method="post" as="button" class="w-full text-left block px-4 py-2.5 text-sm text-red-600 hover:bg-red-50 hover:text-red-700 transition-colors duration-150 flex items-center">
                                Log Out
                            </Link>
                        </div>
                    </div>
                </div>
            </header>

            <!-- Flash Messages -->
            <div v-if="flash?.success" class="mx-8 mt-4 p-4 bg-green-50 border border-green-200 rounded-xl text-sm font-medium text-green-800">
                {{ flash.success }}
            </div>
            <div v-if="flash?.error" class="mx-8 mt-4 p-4 bg-red-50 border border-red-200 rounded-xl text-sm font-medium text-red-800">
                {{ flash.error }}
            </div>

            <!-- Page Content -->
            <main class="flex-1 overflow-x-hidden overflow-y-auto bg-slate-50 p-8">
                <slot />
            </main>
        </div>
    </div>
</template>
