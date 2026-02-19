<script setup>
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import { Head, useForm, Link } from '@inertiajs/vue3';
import { ref, computed } from 'vue';
import { Cropper } from 'vue-advanced-cropper';
import 'vue-advanced-cropper/dist/style.css';

const props = defineProps({
    settings: {
        type: [Object, Array], // Accept both to avoid validation warning if empty array
        default: () => ({}),
    },
});

// Helper to safely access settings
const getSetting = (key) => {
    // If array (empty), return undefined. If object, return value.
    if (Array.isArray(props.settings)) return undefined;
    return props.settings[key];
};

// State
const logoPreview = ref(getSetting('school_logo') ? (getSetting('school_logo').startsWith('/') ? getSetting('school_logo') : '/' + getSetting('school_logo')) : null);
const showCropperModal = ref(false); // Using showCropperModal as requested
const uploadedImage = ref(null);
const cropper = ref(null); // Ref for the cropper instance
const fillBackground = ref(false);
const isFitMode = ref(false);

const activeTab = ref('branding');

const form = useForm({
    _method: 'POST',
    school_name: getSetting('school_name') || '',
    school_address: getSetting('school_address') || '',
    school_phone: getSetting('school_phone') || '',
    sidebar_display_mode: getSetting('sidebar_display_mode') || 'logo', // 'logo' or 'name'
    school_timing_config: getSetting('school_timing_config') || {
        same_time_all_week: true,
        global: { start: '07:30', end: '13:30' },
        days: {
            'Monday': { start: '07:30', end: '13:30', active: true },
            'Tuesday': { start: '07:30', end: '13:30', active: true },
            'Wednesday': { start: '07:30', end: '13:30', active: true },
            'Thursday': { start: '07:30', end: '13:30', active: true },
            'Friday': { start: '07:30', end: '13:30', active: true },
        }
    },
    period_structure_config: (() => {
        const defaults = {
            duration_minutes: 40,
            assembly_minutes: 15,
            breaks: [
                { name: 'e.g. Interval', start: '08:25', end: '08:30' },
                { name: 'Interval', start: '10:30', end: '10:50' }
            ],
            special_assembly: {
                active: false,
                day: 'Monday',
                duration: 45,
                strategy: 'reduce_duration'
            }
        };
        const saved = getSetting('period_structure_config') || {};
        
        // Deep merge or at least robust merge for special_assembly
        return {
            ...defaults,
            ...saved,
            breaks: (saved.breaks && saved.breaks.length > 0) ? saved.breaks : defaults.breaks,
            special_assembly: {
                ...defaults.special_assembly,
                ...(saved.special_assembly || {})
            }
        };
    })(),
    logo: null,
    remove_logo: false, // Flag to remove logo
    active_grades: (getSetting('active_grades') || [1, 2, 3, 4, 5, 6, 7, 8, 9, 10, 11, 12, 13]).map(Number), // Default all, force Int
});

const passwordForm = useForm({
    current_password: '',
    password: '',
    password_confirmation: '',
});

const emailForm = useForm({
    _method: 'PUT',
    mail_host: getSetting('mail_host') || '',
    mail_port: getSetting('mail_port') || '587',
    mail_username: getSetting('mail_username') || '',
    mail_password: getSetting('mail_password') || '',
    mail_encryption: getSetting('mail_encryption') || 'tls',
    mail_from_address: getSetting('mail_from_address') || '',
    mail_from_name: getSetting('mail_from_name') || 'School System',
});

const updatePassword = () => {
    passwordForm.put(route('settings.password.update'), {
        preserveScroll: true,
        onSuccess: () => passwordForm.reset(),
    });
};

const updateEmail = () => {
    emailForm.put(route('settings.email.update'), {
        preserveScroll: true,
    });
};

// Database and System Management Logic
const confirmationModal = ref({
    show: false,
    type: '', // 'restore' | 'reset'
    title: '',
    message: '',
    confirmButtonText: '',
    confirmButtonClass: '',
});

const dataForm = useForm({
    backup_file: null,
    admin_password: '',
});

const onBackupFileChange = (e) => {
    const file = e.target.files[0];
    if (file) {
        dataForm.backup_file = file;
    } else {
        dataForm.backup_file = null;
    }
};

const initiateRestore = () => {
    if (!dataForm.backup_file) {
        alert('Please select a backup file first.');
        return;
    }
    confirmationModal.value = {
        show: true,
        type: 'restore',
        title: 'Confirm Database Restore',
        message: 'Are you sure you want to restore this database? All current data will be replaced. Please enter your admin password to confirm.',
        confirmButtonText: 'Confirm Restore',
        confirmButtonClass: 'bg-red-600 hover:bg-red-500',
    };
};

const initiateReset = () => {
    confirmationModal.value = {
        show: true,
        type: 'reset',
        title: 'Confirm System Reset',
        message: 'Are you sure you want to reset the system to factory defaults? THIS WILL DELETE ALL DATA and log you out. This action cannot be undone.',
        confirmButtonText: 'Reset System',
        confirmButtonClass: 'bg-red-700 hover:bg-red-600',
    };
};

const submitConfirmation = () => {
    if (confirmationModal.value.type === 'restore') {
        dataForm.post(route('backup.restore'), {
            preserveScroll: true,
            onSuccess: () => {
                confirmationModal.value.show = false;
                dataForm.reset();
                alert('Database restored successfully! The page will now reload.');
                window.location.reload();
            },
            onError: () => {
                dataForm.reset('admin_password');
            }
        });
    } else if (confirmationModal.value.type === 'reset') {
        dataForm.post(route('backup.reset'), {
            preserveScroll: true,
            onSuccess: () => {
                 // The backend returns an Inertia location redirect, so this might not even be reached 
                 // if the redirect happens first. But just in case:
                 window.location.href = '/login';
            },
            onError: () => {
                 dataForm.reset('admin_password');
            }
        });
    }
};

// Remove Logo Function
const removeLogo = () => {
    if (confirm('Are you sure you want to remove the logo?')) {
        form.remove_logo = true;
        form.logo = null;
        logoPreview.value = null;
    }
};

// Timing Logic
const toggleSameTime = () => {
    form.school_timing_config.same_time_all_week = !form.school_timing_config.same_time_all_week;
};

const syncGlobalToDays = () => {
    if (form.school_timing_config.same_time_all_week) {
        const { start, end } = form.school_timing_config.global;
        for (const day in form.school_timing_config.days) {
            form.school_timing_config.days[day].start = start;
            form.school_timing_config.days[day].end = end;
        }
    }
};

// Period Structure Logic
// Note: computed and ref imported above at line 4

const previewMode = ref('normal'); // 'normal' or 'special'

const addBreak = () => {
    form.period_structure_config.breaks.push({ name: '', start: '', end: '' });
};

const removeBreak = (index) => {
    form.period_structure_config.breaks.splice(index, 1);
};

// Helper: Time String to Minutes
const timeToMins = (timeStr) => {
    if (!timeStr) return 0;
    const [h, m] = timeStr.split(':').map(Number);
    return h * 60 + m;
};

// Helper: Minutes to Time String (HH:MM)
const minsToTime = (mins) => {
    const h = Math.floor(mins / 60);
    const m = mins % 60;
    return `${String(h).padStart(2, '0')}:${String(m).padStart(2, '0')}`;
};

// Advanced Schedule Algorithm
const simulatedSchedule = computed(() => {
    const schedule = [];
    // Safety Optional Chaining
    const isSpecial = previewMode.value === 'special' && form.period_structure_config.special_assembly?.active;
    
    // 1. Determine Base Parameters
    let assemblyDuration = parseInt(form.period_structure_config.assembly_minutes) || 0;
    let periodDuration = parseInt(form.period_structure_config.duration_minutes) || 40;
    const specialConfig = form.period_structure_config.special_assembly || {};

    // Determine start/end
    let schoolStartStr = form.school_timing_config.global.start;
    let schoolEndStr = form.school_timing_config.global.end;
    
    // If Special Day, use THAT day's timing if custom schedule enabled
    if (!form.school_timing_config.same_time_all_week) {
        const targetDay = isSpecial ? specialConfig.day : 'Monday'; 
        if (form.school_timing_config.days[targetDay]) {
            schoolStartStr = form.school_timing_config.days[targetDay].start;
            schoolEndStr = form.school_timing_config.days[targetDay].end;
        }
    }

    let currentMins = timeToMins(schoolStartStr);
    const schoolEndMins = timeToMins(schoolEndStr);
    
    // Sort breaks
    const sortedBreaks = [...(form.period_structure_config.breaks || [])]
        .filter(b => b.start && b.end)
        .sort((a, b) => timeToMins(a.start) - timeToMins(b.start));

    let adjustedPeriodDuration = periodDuration;

    // === SPECIAL "4+4 SPLIT" MODE ===
    if (isSpecial && specialConfig?.strategy === 'reduce_duration') {
        assemblyDuration = parseInt(specialConfig?.duration) || assemblyDuration;
        
        // 1. Find Main Interval (Longest Break)
        // Find longest break to use as the "Interval"
        let mainInterval = { duration: 0, name: 'Interval' };
        if (sortedBreaks.length > 0) {
            // Find max duration break
            const maxBreak = sortedBreaks.reduce((prev, current) => {
                const prevDur = timeToMins(prev.end) - timeToMins(prev.start);
                const currDur = timeToMins(current.end) - timeToMins(current.start);
                return (prevDur > currDur) ? prev : current;
            });
            mainInterval = {
                duration: timeToMins(maxBreak.end) - timeToMins(maxBreak.start),
                name: maxBreak.name
            };
        }

        // 2. Adjust Period Duration Backwards
        const totalMinutes = schoolEndMins - currentMins;
        const packUpBuffer = 5; 
        const deductions = assemblyDuration + mainInterval.duration + packUpBuffer;
        const availableTeachingTime = totalMinutes - deductions;
        
        // Ensure 8 periods
        adjustedPeriodDuration = Math.floor(availableTeachingTime / 8);
        if (adjustedPeriodDuration < 10) adjustedPeriodDuration = 10; // Safety

        // 3. Build Deterministic Sequence
        
        // Step A: Assembly
        if (assemblyDuration > 0) {
             const endA = currentMins + assemblyDuration;
             schedule.push({
                type: 'assembly',
                name: 'Special Assembly',
                start: minsToTime(currentMins),
                end: minsToTime(endA),
                duration: assemblyDuration
             });
             currentMins = endA;
        }

        // Step B: Periods 1-4
        for (let i = 1; i <= 4; i++) {
            const endP = currentMins + adjustedPeriodDuration;
            schedule.push({
                type: 'period',
                name: `Period ${i}`,
                start: minsToTime(currentMins),
                end: minsToTime(endP),
                duration: adjustedPeriodDuration
            });
            currentMins = endP;
        }

        // Step C: Main Interval
        if (mainInterval.duration > 0) {
            const endI = currentMins + mainInterval.duration;
            schedule.push({
                type: 'break',
                name: mainInterval.name + ' (Shifted)',
                start: minsToTime(currentMins),
                end: minsToTime(endI),
                duration: mainInterval.duration
            });
            currentMins = endI;
        }

        // Step D: Periods 5-8
        for (let i = 5; i <= 8; i++) {
            const endP = currentMins + adjustedPeriodDuration;
            schedule.push({
                type: 'period',
                name: `Period ${i}`,
                start: minsToTime(currentMins),
                end: minsToTime(endP),
                duration: adjustedPeriodDuration
            });
            currentMins = endP;
        }

        // Step E: Pack Up Buffer
        if (schoolEndMins - currentMins > 0) {
             schedule.push({
                type: 'buffer',
                name: 'Pack Up',
                start: minsToTime(currentMins),
                end: minsToTime(schoolEndMins),
                duration: schoolEndMins - currentMins
            });
            currentMins = schoolEndMins;
        }

    } 
    
    // === NORMAL / DROP MODE ===
    else {
        // ... (Existing Logic for Normal Mode) ...
        // Re-implementing simplified Normal Mode Loop for completeness & safety
        
        if (isSpecial) {
             assemblyDuration = parseInt(specialConfig?.duration) || assemblyDuration;
        }

         // A. Add Assembly
        if (assemblyDuration > 0) {
            const assemblyEnd = currentMins + assemblyDuration;
            schedule.push({
                type: 'assembly',
                name: isSpecial ? 'Special Assembly' : 'Morning Assembly',
                start: minsToTime(currentMins),
                end: minsToTime(assemblyEnd),
                duration: assemblyDuration
            });
            currentMins = assemblyEnd;
        }

        let periodCount = 1;
        let loopGuard = 0;
        
        while (currentMins < schoolEndMins && loopGuard < 100) {
            loopGuard++;
            let activeBreak = null;
            let potentialPeriodEnd = currentMins + adjustedPeriodDuration;

            // Check Break Conflicts
            for (const brk of sortedBreaks) {
                const brkStart = timeToMins(brk.start);
                // 1. Current time is exactly break start
                if (currentMins === brkStart) {
                    activeBreak = brk;
                    break;
                }
                // 2. Period overlaps break start (Strict Mode)
                if (currentMins < brkStart && potentialPeriodEnd > brkStart) {
                     if (brkStart - currentMins > 0) {
                         schedule.push({
                            type: 'buffer',
                            name: 'Gap',
                            start: minsToTime(currentMins),
                            end: minsToTime(brkStart),
                            duration: brkStart - currentMins
                        });
                    }
                    currentMins = brkStart;
                    activeBreak = brk;
                    break;
                }
            }

            if (activeBreak) {
                const brkEnd = timeToMins(activeBreak.end);
                schedule.push({
                    type: 'break',
                    name: activeBreak.name,
                    start: activeBreak.start,
                    end: activeBreak.end,
                    duration: brkEnd - timeToMins(activeBreak.start)
                });
                currentMins = brkEnd;
            } else {
                 if (potentialPeriodEnd <= schoolEndMins + 5) {
                     schedule.push({
                        type: 'period',
                        name: `Period ${periodCount++}`,
                        start: minsToTime(currentMins),
                        end: minsToTime(potentialPeriodEnd),
                        duration: adjustedPeriodDuration
                    });
                    currentMins = potentialPeriodEnd;
                } else {
                    if (schoolEndMins - currentMins > 0) {
                         schedule.push({
                            type: 'buffer',
                            name: 'Pack Up',
                            start: minsToTime(currentMins),
                            end: minsToTime(schoolEndMins),
                            duration: schoolEndMins - currentMins
                        });
                    }
                    currentMins = schoolEndMins;
                }
            }
        }
    }

    return {
        slots: schedule,
        totalMinsCalculated: currentMins,
        schoolEndMins: schoolEndMins,
        diff: currentMins - schoolEndMins,
        adjustedDuration: (isSpecial && specialConfig?.strategy === 'reduce_duration') ? adjustedPeriodDuration : null
    };
});

// 1. Handle File Selection
const onFileChange = (event) => {
    const file = event.target.files[0];
    if (file) {
        if (uploadedImage.value) {
             URL.revokeObjectURL(uploadedImage.value);
        }
        uploadedImage.value = URL.createObjectURL(file);
        showCropperModal.value = true;
        // Reset state
        isFitMode.value = false;
        fillBackground.value = false;
        event.target.value = null;
    }
};

// 2. Handle Cropper Apply
const applyCrop = () => {
    if (!cropper.value) return;

    const { canvas } = cropper.value.getResult();
    
    if (canvas) {
        let finalCanvas = canvas;
        const processBlob = (blob) => {
            const file = new File([blob], "school_logo.png", { type: "image/png" });
            form.logo = file;
            logoPreview.value = URL.createObjectURL(blob);
            showCropperModal.value = false;
        };

        if (fillBackground.value) {
            const newCanvas = document.createElement('canvas');
            newCanvas.width = canvas.width;
            newCanvas.height = canvas.height;
            const ctx = newCanvas.getContext('2d');
            
            // Fill White
            ctx.fillStyle = '#FFFFFF';
            ctx.fillRect(0, 0, newCanvas.width, newCanvas.height);
            
            // Draw Image
            ctx.drawImage(canvas, 0, 0);
            
            newCanvas.toBlob(processBlob, 'image/png');
        } else {
            canvas.toBlob(processBlob, 'image/png');
        }
    }
};

const submit = () => {
    form.post(route('settings.update'), {
        preserveScroll: true,
        forceFormData: true,
    });
};
</script>

<template>
    <Head title="System Settings" />

    <AuthenticatedLayout>
        <template #header>
            <h2 class="font-bold text-xl text-gray-800 leading-tight">System Configuration</h2>
        </template>

        <div class="py-12 max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
            <div class="flex flex-col lg:flex-row gap-8">
                
                <!-- Left Navigation Panel -->
                <div class="lg:w-1/3">
                    <div class="bg-white overflow-hidden shadow-sm sm:rounded-xl p-6 sticky top-24">
                        <h3 class="text-lg font-bold text-gray-900 border-b pb-4 mb-4">Settings Menu</h3>
                        <nav class="space-y-1">
                            <button @click="activeTab = 'branding'" :class="{'bg-[#eaf4eb] text-[#2c5f2d] ring-1 ring-[#2c5f2d]/20': activeTab === 'branding', 'text-gray-600 hover:bg-gray-50': activeTab !== 'branding'}" class="w-full flex items-center px-4 py-3 rounded-lg transition-colors text-left font-medium">
                                <svg class="w-5 h-5 mr-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16m14 0h2m-2 0h-5m-9 0H3m2 0h5M9 7h1m-1 4h1m4-4h1m-1 4h1m-5 10v-5a1 1 0 011-1h2a1 1 0 011 1v5m-4 0h4"></path></svg>
                                Branding & Details
                            </button>
                            <button @click="activeTab = 'security'" :class="{'bg-[#eaf4eb] text-[#2c5f2d] ring-1 ring-[#2c5f2d]/20': activeTab === 'security', 'text-gray-600 hover:bg-gray-50': activeTab !== 'security'}" class="w-full flex items-center px-4 py-3 rounded-lg transition-colors text-left font-medium">
                                <svg class="w-5 h-5 mr-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z"></path></svg>
                                Security & Access
                            </button>
                            <button @click="activeTab = 'email'" :class="{'bg-[#eaf4eb] text-[#2c5f2d] ring-1 ring-[#2c5f2d]/20': activeTab === 'email', 'text-gray-600 hover:bg-gray-50': activeTab !== 'email'}" class="w-full flex items-center px-4 py-3 rounded-lg transition-colors text-left font-medium">
                                <svg class="w-5 h-5 mr-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 8l7.89 5.26a2 2 0 002.22 0L21 8M5 19h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z"></path></svg>
                                Email Configuration
                            </button>
                            <button @click="activeTab = 'data'" :class="{'bg-[#eaf4eb] text-[#2c5f2d] ring-1 ring-[#2c5f2d]/20': activeTab === 'data', 'text-gray-600 hover:bg-gray-50': activeTab !== 'data'}" class="w-full flex items-center px-4 py-3 rounded-lg transition-colors text-left font-medium">
                                <svg class="w-5 h-5 mr-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 7v10c0 2.21 3.582 4 8 4s8-1.79 8-4V7M4 7c0 2.21 3.582 4 8 4s8-1.79 8-4M4 7c0-2.21 3.582-4 8-4s8 1.79 8 4m0 5c0 2.21-3.582 4-8 4s-8-1.79-8-4"></path></svg>
                                Data Management
                            </button>
                        </nav>
                    </div>
                </div>

                <!-- Right Form Area -->
                <div class="lg:w-2/3">
                    <div v-if="activeTab === 'branding'">
                        <form @submit.prevent="submit" class="bg-white shadow-sm sm:rounded-xl overflow-hidden border border-gray-100">
                        <div class="px-8 py-6 border-b border-gray-100 bg-gray-50/30 flex justify-between items-center">
                            <div>
                                <h1 class="text-3xl font-extrabold text-gray-900 tracking-tight">System Configuration</h1>
                                <p class="text-gray-500 mt-2">Manage school profile, timings, and core settings.</p>
                            </div>
                            <div class="flex items-center gap-3">
                                <Link :href="route('subjects.index')" class="bg-white border border-gray-300 text-gray-700 px-4 py-2 rounded-lg font-medium hover:bg-gray-50 transition-colors shadow-sm flex items-center gap-2">
                                    <svg xmlns="http://www.w3.org/2000/svg" class="h-5 w-5 text-gray-500" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 6.253v13m0-13C10.832 5.477 9.246 5 7.5 5S4.168 5.477 3 6.253v13C4.168 18.477 5.754 18 7.5 18s3.332.477 4.5 1.253m0-13C13.168 5.477 14.754 5 16.5 5c1.747 0 3.332.477 4.5 1.253v13C19.832 18.477 18.247 18 16.5 18c-1.746 0-3.332.477-4.5 1.253" />
                                    </svg>
                                    Manage Subjects
                                </Link>
                            </div>
                        </div>

                        <div class="p-8 space-y-8">
                            
                            <!-- Logo Section -->
                            <div class="flex flex-col sm:flex-row items-start gap-8">
                                <div class="shrink-0 relative group mx-auto sm:mx-0">
                                    <div class="w-40 h-40 rounded-xl border-2 border-dashed border-gray-300 flex items-center justify-center bg-gray-50 overflow-hidden relative">
                                        <img v-if="logoPreview" :src="logoPreview" class="w-full h-full object-contain p-2" />
                                        <div v-else class="text-gray-400 flex flex-col items-center">
                                            <svg class="w-12 h-12 mb-2" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16l4.586-4.586a2 2 0 012.828 0L16 16m-2-2l1.586-1.586a2 2 0 012.828 0L20 14m-6-6h.01M6 20h12a2 2 0 002-2V6a2 2 0 00-2-2H6a2 2 0 00-2 2v12a2 2 0 002 2z"></path></svg>
                                            <span class="text-xs font-semibold">No Logo</span>
                                        </div>
                                    </div>
                                    
                                    <!-- Action Buttons -->
                                    <div class="mt-3 flex gap-2">
                                        <label class="flex-1 inline-flex items-center justify-center px-3 py-2 bg-white border border-gray-300 rounded-lg font-semibold text-xs text-gray-700 uppercase tracking-widest shadow-sm hover:bg-gray-50 focus:outline-none focus:ring-2 focus:ring-[#2c5f2d] focus:ring-offset-2 disabled:opacity-25 transition ease-in-out duration-150 cursor-pointer">
                                            <svg class="w-4 h-4 mr-1" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 9a2 2 0 012-2h.93a2 2 0 001.664-.89l.812-1.22A2 2 0 0110.07 4h3.86a2 2 0 011.664.89l.812 1.22A2 2 0 0018.07 7H19a2 2 0 012 2v9a2 2 0 01-2 2H5a2 2 0 01-2-2V9z"></path><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 13a3 3 0 11-6 0 3 3 0 016 0z"></path></svg>
                                            Change
                                            <input type="file" @change="onFileChange" accept="image/*" class="hidden" />
                                        </label>
                                        <button v-if="logoPreview" type="button" @click="removeLogo" class="inline-flex items-center justify-center px-3 py-2 bg-red-50 border border-red-200 rounded-lg font-semibold text-xs text-red-600 uppercase tracking-widest shadow-sm hover:bg-red-100 focus:outline-none focus:ring-2 focus:ring-red-500 focus:ring-offset-2 transition ease-in-out duration-150">
                                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"></path></svg>
                                        </button>
                                    </div>
                                </div>

                                <div class="flex-1 space-y-6 w-full">
                                     <!-- Sidebar Display Mode -->
                                    <div>
                                        <label class="block text-sm font-bold text-gray-700 mb-2">Sidebar Display</label>
                                        <p class="text-xs text-gray-500 mb-3">Choose what to show in the sidebar header</p>
                                        <div class="flex gap-3">
                                            <label class="flex-1 relative flex items-center justify-center p-3 border rounded-xl cursor-pointer transition-all"
                                                :class="form.sidebar_display_mode === 'logo' ? 'border-[#2c5f2d] bg-[#eaf4eb] ring-1 ring-[#2c5f2d]/20' : 'border-gray-200 bg-white hover:border-gray-300'">
                                                <input type="radio" v-model="form.sidebar_display_mode" value="logo" class="sr-only">
                                                <div class="text-center">
                                                    <svg class="w-6 h-6 mx-auto mb-1" :class="form.sidebar_display_mode === 'logo' ? 'text-[#2c5f2d]' : 'text-gray-400'" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16l4.586-4.586a2 2 0 012.828 0L16 16m-2-2l1.586-1.586a2 2 0 012.828 0L20 14m-6-6h.01M6 20h12a2 2 0 002-2V6a2 2 0 00-2-2H6a2 2 0 00-2 2v12a2 2 0 002 2z"></path></svg>
                                                    <span class="text-xs font-bold" :class="form.sidebar_display_mode === 'logo' ? 'text-[#2c5f2d]' : 'text-gray-600'">Logo</span>
                                                </div>
                                                <svg v-if="form.sidebar_display_mode === 'logo'" class="absolute top-2 right-2 w-4 h-4 text-[#2c5f2d]" fill="currentColor" viewBox="0 0 20 20"><path fill-rule="evenodd" d="M16.707 5.293a1 1 0 010 1.414l-8 8a1 1 0 01-1.414 0l-4-4a1 1 0 011.414-1.414L8 12.586l7.293-7.293a1 1 0 011.414 0z" clip-rule="evenodd"></path></svg>
                                            </label>
                                            <label class="flex-1 relative flex items-center justify-center p-3 border rounded-xl cursor-pointer transition-all"
                                                :class="form.sidebar_display_mode === 'name' ? 'border-[#2c5f2d] bg-[#eaf4eb] ring-1 ring-[#2c5f2d]/20' : 'border-gray-200 bg-white hover:border-gray-300'">
                                                <input type="radio" v-model="form.sidebar_display_mode" value="name" class="sr-only">
                                                <div class="text-center">
                                                    <svg class="w-6 h-6 mx-auto mb-1" :class="form.sidebar_display_mode === 'name' ? 'text-[#2c5f2d]' : 'text-gray-400'" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h7"></path></svg>
                                                    <span class="text-xs font-bold" :class="form.sidebar_display_mode === 'name' ? 'text-[#2c5f2d]' : 'text-gray-600'">Name</span>
                                                </div>
                                                <svg v-if="form.sidebar_display_mode === 'name'" class="absolute top-2 right-2 w-4 h-4 text-[#2c5f2d]" fill="currentColor" viewBox="0 0 20 20"><path fill-rule="evenodd" d="M16.707 5.293a1 1 0 010 1.414l-8 8a1 1 0 01-1.414 0l-4-4a1 1 0 011.414-1.414L8 12.586l7.293-7.293a1 1 0 011.414 0z" clip-rule="evenodd"></path></svg>
                                            </label>
                                        </div>
                                    </div>

                                    <hr class="border-gray-100" />

                                     <!-- School Name -->
                                    <div>
                                        <label class="block text-sm font-bold text-gray-700 mb-1">School Name</label>
                                        <input v-model="form.school_name" type="text" class="w-full rounded-lg border-gray-300 focus:border-[#2c5f2d] focus:ring-[#2c5f2d] shadow-sm transition-colors" placeholder="e.g. AM/Rajagalathanna Maha Vidyalaya">
                                        <div v-if="form.errors.school_name" class="text-red-500 text-xs mt-1">{{ form.errors.school_name }}</div>
                                    </div>

                                    <!-- Phone -->
                                    <div>
                                        <label class="block text-sm font-bold text-gray-700 mb-1">Phone Number</label>
                                        <input v-model="form.school_phone" type="text" class="w-full rounded-lg border-gray-300 focus:border-[#2c5f2d] focus:ring-[#2c5f2d] shadow-sm transition-colors" placeholder="e.g. 063-2270XXX">
                                    </div>
                                </div>
                            </div>

                            <hr class="border-gray-100" />

                            <!-- Address -->
                            <div>
                                <label class="block text-sm font-bold text-gray-700 mb-1">School Address</label>
                                <textarea v-model="form.school_address" rows="3" class="w-full rounded-lg border-gray-300 focus:border-[#2c5f2d] focus:ring-[#2c5f2d] shadow-sm transition-colors" placeholder="Enter the full postal address..."></textarea>
                            </div>

                        </div>

                        <!-- Grade Configuration -->
                        <div class="px-8 py-6 border-b border-gray-100 bg-gray-50/30 border-t">
                            <h3 class="text-lg font-bold text-gray-900">School Grades</h3>
                            <p class="text-sm text-gray-500 mt-1">Select the grades active in your school.</p>
                        </div>
                        <div class="p-8">
                             <div class="grid grid-cols-3 sm:grid-cols-4 md:grid-cols-7 gap-4">
                                <label v-for="grade in 13" :key="grade" class="relative flex items-center justify-center p-4 border rounded-xl cursor-pointer transition-all"
                                    :class="form.active_grades.includes(grade) ? 'bg-green-50 border-[#2c5f2d] text-[#2c5f2d] shadow-sm' : 'bg-white border-gray-200 text-gray-500 hover:border-gray-300'"
                                >
                                    <input type="checkbox" :value="grade" v-model="form.active_grades" class="absolute opacity-0 w-full h-full cursor-pointer">
                                    <span class="font-bold text-lg">Grade {{ grade }}</span>
                                    
                                    <!-- Check Icon -->
                                    <div v-if="form.active_grades.includes(grade)" class="absolute top-1 right-1 text-[#2c5f2d]">
                                        <svg class="w-4 h-4" fill="currentColor" viewBox="0 0 20 20"><path fill-rule="evenodd" d="M16.707 5.293a1 1 0 010 1.414l-8 8a1 1 0 01-1.414 0l-4-4a1 1 0 011.414-1.414L8 12.586l7.293-7.293a1 1 0 011.414 0z" clip-rule="evenodd"></path></svg>
                                    </div>
                                </label>
                             </div>
                        </div>

                        <!-- Footer -->
                        <div class="px-8 py-5 bg-gray-50 flex items-center justify-between border-t border-gray-100">
                             <div class="text-xs text-gray-500 italic">
                                Last updated: Now
                             </div>
                             <div class="flex items-center gap-3">
                                <transition enter-active-class="transition ease-in-out" enter-from-class="opacity-0" leave-active-class="transition ease-in-out" leave-to-class="opacity-0">
                                    <p v-if="form.recentlySuccessful" class="text-sm font-bold text-[#2c5f2d]">Saved Successfully.</p>
                                </transition>
                                
                                <button type="submit" :disabled="form.processing" class="inline-flex items-center px-6 py-2.5 bg-[#2c5f2d] border border-transparent rounded-xl font-bold text-sm text-white uppercase tracking-wide hover:bg-[#1e4420] active:bg-[#163318] focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-[#2c5f2d] shadow-lg hover:shadow-xl transition-all disabled:opacity-50">
                                    <svg v-if="form.processing" class="animate-spin -ml-1 mr-2 h-4 w-4 text-white" fill="none" viewBox="0 0 24 24"><circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle><path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path></svg>
                                    {{ form.processing ? 'Saving...' : 'Save Changes' }}
                                </button>
                             </div>
                        </div>
                    </form>

                    <!-- School Timings Section -->
                    <div id="timings" class="mt-8 bg-white shadow-sm sm:rounded-xl overflow-hidden border border-gray-100">
                        <div class="px-8 py-6 border-b border-gray-100 bg-gray-50/30">
                            <h3 class="text-lg font-bold text-gray-900">School Timings</h3>
                            <p class="text-sm text-gray-500 mt-1">Configure start and end times for the school day.</p>
                        </div>
                        
                        <div class="p-8">
                            <div class="flex items-center justify-between mb-6">
                                <span class="text-sm font-bold text-gray-700">Same Schedule All Week</span>
                                <button 
                                    type="button" 
                                    @click="toggleSameTime"
                                    :class="form.school_timing_config.same_time_all_week ? 'bg-[#2c5f2d]' : 'bg-gray-200'"
                                    class="relative inline-flex h-6 w-11 flex-shrink-0 cursor-pointer rounded-full border-2 border-transparent transition-colors duration-200 ease-in-out focus:outline-none focus:ring-2 focus:ring-[#2c5f2d] focus:ring-offset-2"
                                >
                                    <span 
                                        :class="form.school_timing_config.same_time_all_week ? 'translate-x-5' : 'translate-x-0'"
                                        class="pointer-events-none inline-block h-5 w-5 transform rounded-full bg-white shadow ring-0 transition duration-200 ease-in-out"
                                    ></span>
                                </button>
                            </div>

                             <!-- Global Time Picker -->
                            <div v-if="form.school_timing_config.same_time_all_week" class="grid grid-cols-2 gap-6 p-6 bg-gray-50 rounded-xl border border-gray-200">
                                <div>
                                    <label class="block text-xs font-bold text-gray-500 uppercase tracking-wide mb-2">Start Time</label>
                                    <input 
                                        type="time" 
                                        v-model="form.school_timing_config.global.start" 
                                        @change="syncGlobalToDays"
                                        class="w-full rounded-lg border-gray-300 focus:border-[#2c5f2d] focus:ring-[#2c5f2d] shadow-sm text-lg font-mono font-bold text-center"
                                    >
                                </div>
                                <div>
                                    <label class="block text-xs font-bold text-gray-500 uppercase tracking-wide mb-2">End Time</label>
                                    <input 
                                        type="time" 
                                        v-model="form.school_timing_config.global.end" 
                                        @change="syncGlobalToDays"
                                        class="w-full rounded-lg border-gray-300 focus:border-[#2c5f2d] focus:ring-[#2c5f2d] shadow-sm text-lg font-mono font-bold text-center"
                                    >
                                </div>
                            </div>

                            <!-- Daily List -->
                            <div v-else class="space-y-3">
                                <div v-for="(config, day) in form.school_timing_config.days" :key="day" class="flex items-center gap-4 p-3 hover:bg-gray-50 rounded-lg transition-colors border border-transparent hover:border-gray-100">
                                    <div class="w-32 font-bold text-gray-700">{{ day }}</div>
                                    <input 
                                        type="time" 
                                        v-model="config.start"
                                        class="rounded-lg border-gray-300 focus:border-[#2c5f2d] focus:ring-[#2c5f2d] shadow-sm font-mono text-sm"
                                    >
                                    <span class="text-gray-400 font-bold">-</span>
                                    <input 
                                        type="time" 
                                        v-model="config.end"
                                        class="rounded-lg border-gray-300 focus:border-[#2c5f2d] focus:ring-[#2c5f2d] shadow-sm font-mono text-sm"
                                    >
                                </div>
                            </div>
                            
                            <!-- Save Button for Timings specifically if needed, but main form save handles all -->
                             <div class="mt-6 pt-6 border-t border-gray-100 flex justify-end">
                                <button type="button" @click="submit" :disabled="form.processing" class="inline-flex items-center px-6 py-2.5 bg-[#2c5f2d] border border-transparent rounded-xl font-bold text-sm text-white uppercase tracking-wide hover:bg-[#1e4420] active:bg-[#163318] focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-[#2c5f2d] shadow-lg hover:shadow-xl transition-all disabled:opacity-50">
                                    {{ form.processing ? 'Saving...' : 'Save Configuration' }}
                                </button>
                             </div>
                        </div>
                    </div>

                    <!-- Period Structure & Preview Section -->
                    <div class="mt-8 flex flex-col xl:flex-row gap-8">
                        
                        <!-- Configuration Form -->
                        <div class="flex-1 bg-white shadow-sm sm:rounded-xl overflow-hidden border border-gray-100">
                            <div class="px-8 py-6 border-b border-gray-100 bg-gray-50/30">
                                <h3 class="text-lg font-bold text-gray-900">Period Structure</h3>
                                <p class="text-sm text-gray-500 mt-1">Define how classes and breaks divide the day.</p>
                            </div>
                            <div class="p-8 space-y-6">
                                
                                <!-- Assembly & Duration Grid -->
                                <div class="grid grid-cols-2 gap-6">
                                    <div class="bg-yellow-50 p-4 rounded-xl border border-yellow-200">
                                        <label class="block text-xs font-bold text-yellow-800 uppercase tracking-wide mb-2">Morning Assembly</label>
                                        <div class="relative">
                                            <input 
                                                type="number" 
                                                v-model="form.period_structure_config.assembly_minutes"
                                                class="w-full rounded-lg border-yellow-300 focus:border-yellow-500 focus:ring-yellow-500 shadow-sm font-mono text-lg font-bold bg-white"
                                            >
                                            <span class="absolute right-3 top-2.5 text-xs font-bold text-yellow-600">min</span>
                                        </div>
                                    </div>
                                    <div class="bg-blue-50 p-4 rounded-xl border border-blue-200">
                                        <label class="block text-xs font-bold text-blue-800 uppercase tracking-wide mb-2">Period Duration</label>
                                        <div class="relative">
                                            <input 
                                                type="number" 
                                                v-model="form.period_structure_config.duration_minutes"
                                                class="w-full rounded-lg border-blue-300 focus:border-blue-500 focus:ring-blue-500 shadow-sm font-mono text-lg font-bold bg-white"
                                            >
                                            <span class="absolute right-3 top-2.5 text-xs font-bold text-blue-600">min</span>
                                        </div>
                                    </div>
                                </div>

                                <hr class="border-gray-100" />

                                <!-- Breaks -->
                                <div>
                                    <div class="flex justify-between items-center mb-4">
                                        <label class="block text-sm font-bold text-gray-700">Intervals & Breaks</label>
                                        <button @click="addBreak" type="button" class="text-xs font-bold text-[#2c5f2d] uppercase hover:underline">+ Add Break</button>
                                    </div>
                                    
                                    <div class="space-y-3">
                                        <div v-for="(brk, index) in form.period_structure_config.breaks" :key="index" class="flex items-center gap-3 p-3 bg-gray-50 rounded-xl border border-gray-200 group transition-all hover:bg-white hover:shadow-sm">
                                            
                                            <!-- Drag Handle (Visual) -->
                                            <div class="text-gray-300 cursor-move">
                                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 8h16M4 16h16"></path></svg>
                                            </div>

                                            <div class="flex-1">
                                                <label class="block text-[10px] font-bold text-gray-400 uppercase tracking-wider mb-1">Name</label>
                                                <input type="text" v-model="brk.name" placeholder="e.g. Interval" class="w-full rounded-lg border-gray-300 text-sm font-bold focus:ring-[#2c5f2d] focus:border-[#2c5f2d] bg-white">
                                            </div>

                                            <div>
                                                <label class="block text-[10px] font-bold text-gray-400 uppercase tracking-wider mb-1">Start</label>
                                                <input type="time" v-model="brk.start" class="rounded-lg border-gray-300 text-sm font-mono focus:ring-[#2c5f2d] focus:border-[#2c5f2d] bg-white">
                                            </div>

                                            <div class="pt-5 text-gray-400 font-bold">-</div>

                                            <div>
                                                <label class="block text-[10px] font-bold text-gray-400 uppercase tracking-wider mb-1">End</label>
                                                <input type="time" v-model="brk.end" class="rounded-lg border-gray-300 text-sm font-mono focus:ring-[#2c5f2d] focus:border-[#2c5f2d] bg-white">
                                            </div>

                                            <!-- Duration Badge -->
                                            <div v-if="brk.start && brk.end" class="pt-5">
                                                <span class="px-2 py-1 rounded bg-gray-200 text-xs font-mono font-bold text-gray-600">
                                                    {{ Math.max(0, timeToMins(brk.end) - timeToMins(brk.start)) }}m
                                                </span>
                                            </div>

                                            <div class="pt-5">
                                                <button @click="removeBreak(index)" type="button" class="p-2 text-gray-400 hover:text-red-600 hover:bg-red-50 rounded-lg transition-colors" title="Remove Break">
                                                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"></path></svg>
                                                </button>
                                            </div>
                                        </div>
                                        <p v-if="form.period_structure_config.breaks.length === 0" class="text-sm text-gray-500 italic text-center py-4 bg-gray-50 rounded-xl border border-dashed border-gray-300">
                                            No breaks added. Creating a continuous schedule.
                                        </p>
                                    </div>
                                </div>

                                <hr class="border-gray-100" />
                                
                                <!-- Special Assembly Config -->
                                <div class="bg-indigo-50 border border-indigo-100 rounded-xl p-6">
                                    <div class="flex items-center justify-between mb-4">
                                        <div>
                                            <h4 class="text-sm font-bold text-indigo-900">Special Assembly Day (e.g. Monday)</h4>
                                            <p class="text-xs text-indigo-600 mt-1">Configure days with longer assemblies.</p>
                                        </div>
                                        
                                        <!-- Toggle -->
                                        <button 
                                            type="button" 
                                            @click="form.period_structure_config.special_assembly.active = !form.period_structure_config.special_assembly.active"
                                            :class="form.period_structure_config.special_assembly.active ? 'bg-indigo-600' : 'bg-gray-200'"
                                            class="relative inline-flex h-6 w-11 flex-shrink-0 cursor-pointer rounded-full border-2 border-transparent transition-colors duration-200 ease-in-out focus:outline-none focus:ring-2 focus:ring-indigo-600 focus:ring-offset-2"
                                        >
                                            <span 
                                                :class="form.period_structure_config.special_assembly.active ? 'translate-x-5' : 'translate-x-0'"
                                                class="pointer-events-none inline-block h-5 w-5 transform rounded-full bg-white shadow ring-0 transition duration-200 ease-in-out"
                                            ></span>
                                        </button>
                                    </div>

                                    <div v-if="form.period_structure_config.special_assembly.active" class="space-y-4">
                                        <div class="grid grid-cols-2 gap-4">
                                            <div>
                                                <label class="block text-xs font-bold text-indigo-800 uppercase tracking-wide mb-1">Day</label>
                                                <select v-model="form.period_structure_config.special_assembly.day" class="w-full rounded-lg border-indigo-200 text-sm focus:ring-indigo-500 focus:border-indigo-500">
                                                    <option v-for="day in ['Monday','Tuesday','Wednesday','Thursday','Friday']" :key="day" :value="day">{{ day }}</option>
                                                </select>
                                            </div>
                                            <div>
                                                <label class="block text-xs font-bold text-indigo-800 uppercase tracking-wide mb-1">Duration (Min)</label>
                                                <input type="number" v-model="form.period_structure_config.special_assembly.duration" class="w-full rounded-lg border-indigo-200 text-sm font-bold focus:ring-indigo-500 focus:border-indigo-500">
                                            </div>
                                        </div>

                                        <!-- Strategy Selection -->
                                        <div class="space-y-2">
                                            <label class="block text-xs font-bold text-indigo-800 uppercase tracking-wide">Adjustment Strategy</label>
                                            
                                            <label class="flex items-start p-3 bg-white border border-indigo-100 rounded-lg cursor-pointer hover:border-indigo-300 transition-colors">
                                                <input type="radio" value="reduce_duration" v-model="form.period_structure_config.special_assembly.strategy" class="mt-1 text-indigo-600 focus:ring-indigo-500">
                                                <div class="ml-3">
                                                    <span class="block text-sm font-bold text-indigo-900">Proportional Reduction</span>
                                                    <span class="block text-xs text-gray-500">Shrink all periods slightly (e.g. to 35m) to keep the same number of periods.</span>
                                                </div>
                                            </label>

                                            <label class="flex items-start p-3 bg-white border border-indigo-100 rounded-lg cursor-pointer hover:border-indigo-300 transition-colors">
                                                <input type="radio" value="drop_period" v-model="form.period_structure_config.special_assembly.strategy" class="mt-1 text-indigo-600 focus:ring-indigo-500">
                                                <div class="ml-3">
                                                    <span class="block text-sm font-bold text-indigo-900">Drop Last Period</span>
                                                    <span class="block text-xs text-gray-500">Keep standard duration, but end up with fewer periods.</span>
                                                </div>
                                            </label>
                                        </div>
                                    </div>
                                </div>
                                
                                <button type="button" @click="submit" :disabled="form.processing" class="w-full inline-flex justify-center items-center px-6 py-3 bg-[#2c5f2d] border border-transparent rounded-xl font-bold text-sm text-white uppercase tracking-wide hover:bg-[#1e4420] shadow-lg disabled:opacity-50 mt-4">
                                    Save Structure
                                </button>
                            </div>
                        </div>

                        <!-- Smart Preview -->
                        <div class="xl:w-80 flex-shrink-0">
                            <div class="bg-white shadow-sm sm:rounded-xl overflow-hidden border border-gray-100 sticky top-24">
                                <div class="px-6 py-4 border-b border-gray-100 bg-gray-50/50">
                                    <h3 class="font-bold text-gray-900 mb-2">Schedule Preview</h3>
                                    
                                    <!-- Preview Switcher -->
                                    <div v-if="form.period_structure_config.special_assembly.active" class="flex bg-gray-200 rounded-lg p-1">
                                        <button 
                                            @click="previewMode = 'normal'"
                                            class="flex-1 text-xs font-bold py-1.5 rounded-md transition-all"
                                            :class="previewMode === 'normal' ? 'bg-white text-gray-800 shadow-sm' : 'text-gray-500 hover:text-gray-700'"
                                        >
                                            Normal
                                        </button>
                                        <button 
                                            @click="previewMode = 'special'"
                                            class="flex-1 text-xs font-bold py-1.5 rounded-md transition-all"
                                            :class="previewMode === 'special' ? 'bg-white text-indigo-600 shadow-sm' : 'text-gray-500 hover:text-gray-700'"
                                        >
                                            Special
                                        </button>
                                    </div>
                                    <p v-else class="text-xs text-gray-500">Based on Monday's Start Time</p>
                                </div>
                                
                                <div class="p-4 bg-gray-50 h-full max-h-[600px] overflow-y-auto">
                                    
                                    <!-- Adjustment Badge -->
                                    <div v-if="simulatedSchedule.adjustedDuration && simulatedSchedule.adjustedDuration !== form.period_structure_config.duration_minutes" class="mb-4 bg-indigo-100 text-indigo-800 px-3 py-2 rounded-lg text-xs font-bold border border-indigo-200 text-center">
                                        ⚡ Periods adjusted to {{ simulatedSchedule.adjustedDuration }} mins
                                    </div>
                                    
                                    <div class="space-y-2 relative">
                                        <!-- Vertical Line -->
                                        <div class="absolute left-4 top-2 bottom-2 w-0.5 bg-gray-200"></div>

                                        <div v-for="(slot, idx) in simulatedSchedule.slots" :key="idx" class="relative pl-10">
                                            
                                            <!-- Dot -->
                                            <div 
                                                class="absolute left-2.5 top-3 w-3 h-3 rounded-full border-2 border-white shadow-sm z-10"
                                                :class="{
                                                    'bg-yellow-400': slot.type === 'assembly',
                                                    'bg-green-600': slot.type === 'period',
                                                    'bg-gray-400': slot.type === 'break',
                                                    'bg-red-400': slot.type === 'buffer',
                                                }"
                                            ></div>

                                            <div class="p-3 rounded-lg border shadow-sm text-xs transition-colors"
   :class="{
       'bg-yellow-50 border-yellow-200 text-yellow-900': slot.type === 'assembly',
       'bg-green-50 border-green-200 text-green-900': slot.type === 'period',
       'bg-gray-50 border-gray-200 text-gray-600': slot.type === 'break',
       'bg-red-50 border-red-200 text-red-900': slot.type === 'buffer',
   }"
>
    <div class="flex justify-between items-start">
        <span class="font-bold">{{ slot.name }}</span>
        <span class="font-mono opacity-70">{{ slot.duration }}m</span>
    </div>
    <div class="mt-1 font-mono opacity-80">
        {{ slot.start }} - {{ slot.end }}
    </div>
</div>
                                        </div>
                                    </div>

                                    <!-- Status Widget -->
                                    <div class="mt-6 p-3 rounded-lg text-center text-xs font-bold border"
                                        :class="{
                                            'bg-green-50 text-green-700 border-green-200': simulatedSchedule.diff === 0,
                                            'bg-red-50 text-red-700 border-red-200': simulatedSchedule.diff > 0,
                                            'bg-yellow-50 text-yellow-700 border-yellow-200': simulatedSchedule.diff < 0
                                        }"
                                    >
                                        <div v-if="simulatedSchedule.diff === 0">Perfect Match! ✅</div>
                                        <div v-else-if="simulatedSchedule.diff > 0">Overruns by {{ simulatedSchedule.diff }} mins ⚠️</div>
                                        <div v-else>Gap of {{ Math.abs(simulatedSchedule.diff) }} mins left ⏳</div>
                                        <div class="mt-1 font-mono opacity-75">Ends at {{ minsToTime(simulatedSchedule.totalMinsCalculated) }}</div>
                                    </div>

                                </div>
                            </div>
                        </div>
                    </div>
                    </div>

                    <!-- Security Tab -->
                    <div v-if="activeTab === 'security'" class="bg-white shadow-sm sm:rounded-xl overflow-hidden border border-gray-100">
                        <div class="px-8 py-6 border-b border-gray-100 bg-gray-50/30">
                            <h3 class="text-lg font-bold text-gray-900">Security & Access</h3>
                            <p class="text-sm text-gray-500 mt-1">Manage password and account security.</p>
                        </div>
                        <div class="p-8">
                            <form @submit.prevent="updatePassword" class="space-y-6 max-w-xl">
                                <div>
                                    <label class="block text-sm font-bold text-gray-700 mb-1">Current Password</label>
                                    <input v-model="passwordForm.current_password" type="password" class="w-full rounded-lg border-gray-300 focus:border-[#2c5f2d] focus:ring-[#2c5f2d] shadow-sm" required>
                                    <div v-if="passwordForm.errors.current_password" class="text-red-500 text-xs mt-1">{{ passwordForm.errors.current_password }}</div>
                                </div>
                                <div>
                                    <label class="block text-sm font-bold text-gray-700 mb-1">New Password</label>
                                    <input v-model="passwordForm.password" type="password" class="w-full rounded-lg border-gray-300 focus:border-[#2c5f2d] focus:ring-[#2c5f2d] shadow-sm" required>
                                    <div v-if="passwordForm.errors.password" class="text-red-500 text-xs mt-1">{{ passwordForm.errors.password }}</div>
                                </div>
                                <div>
                                    <label class="block text-sm font-bold text-gray-700 mb-1">Confirm New Password</label>
                                    <input v-model="passwordForm.password_confirmation" type="password" class="w-full rounded-lg border-gray-300 focus:border-[#2c5f2d] focus:ring-[#2c5f2d] shadow-sm" required>
                                </div>
                                <button type="submit" :disabled="passwordForm.processing" class="px-6 py-2 bg-[#2c5f2d] text-white font-bold rounded-lg hover:bg-[#1e4420] transition-colors disabled:opacity-50">
                                    Update Password
                                </button>
                            </form>
                        </div>
                    </div>

                    <!-- Email Tab -->
                    <div v-if="activeTab === 'email'" class="bg-white shadow-sm sm:rounded-xl overflow-hidden border border-gray-100">
                        <div class="px-8 py-6 border-b border-gray-100 bg-gray-50/30">
                            <h3 class="text-lg font-bold text-gray-900">Email Configuration</h3>
                            <p class="text-sm text-gray-500 mt-1">Configure SMTP settings for outgoing emails.</p>
                        </div>
                        <div class="p-8">
                            <form @submit.prevent="updateEmail" class="space-y-6 max-w-xl">
                                <div class="grid grid-cols-2 gap-6">
                                    <div>
                                        <label class="block text-sm font-bold text-gray-700 mb-1">Mail Host</label>
                                        <input v-model="emailForm.mail_host" type="text" class="w-full rounded-lg border-gray-300 focus:border-[#2c5f2d] focus:ring-[#2c5f2d] shadow-sm" placeholder="smtp.gmail.com">
                                        <div v-if="emailForm.errors.mail_host" class="text-red-500 text-xs mt-1">{{ emailForm.errors.mail_host }}</div>
                                    </div>
                                    <div>
                                        <label class="block text-sm font-bold text-gray-700 mb-1">Port</label>
                                        <input v-model="emailForm.mail_port" type="text" class="w-full rounded-lg border-gray-300 focus:border-[#2c5f2d] focus:ring-[#2c5f2d] shadow-sm" placeholder="587">
                                        <div v-if="emailForm.errors.mail_port" class="text-red-500 text-xs mt-1">{{ emailForm.errors.mail_port }}</div>
                                    </div>
                                </div>
                                <div class="grid grid-cols-2 gap-6">
                                    <div>
                                        <label class="block text-sm font-bold text-gray-700 mb-1">Username</label>
                                        <input v-model="emailForm.mail_username" type="text" class="w-full rounded-lg border-gray-300 focus:border-[#2c5f2d] focus:ring-[#2c5f2d] shadow-sm">
                                    </div>
                                    <div>
                                        <label class="block text-sm font-bold text-gray-700 mb-1">Password</label>
                                        <input v-model="emailForm.mail_password" type="password" class="w-full rounded-lg border-gray-300 focus:border-[#2c5f2d] focus:ring-[#2c5f2d] shadow-sm">
                                    </div>
                                </div>
                                <div class="grid grid-cols-2 gap-6">
                                    <div>
                                        <label class="block text-sm font-bold text-gray-700 mb-1">From Address</label>
                                        <input v-model="emailForm.mail_from_address" type="email" class="w-full rounded-lg border-gray-300 focus:border-[#2c5f2d] focus:ring-[#2c5f2d] shadow-sm" placeholder="admin@school.com">
                                    </div>
                                    <div>
                                         <label class="block text-sm font-bold text-gray-700 mb-1">Encryption</label>
                                         <select v-model="emailForm.mail_encryption" class="w-full rounded-lg border-gray-300 focus:border-[#2c5f2d] focus:ring-[#2c5f2d] shadow-sm">
                                            <option value="tls">TLS</option>
                                            <option value="ssl">SSL</option>
                                            <option value="null">None</option>
                                         </select>
                                    </div>
                                </div>
                                <button type="submit" :disabled="emailForm.processing" class="px-6 py-2 bg-[#2c5f2d] text-white font-bold rounded-lg hover:bg-[#1e4420] transition-colors disabled:opacity-50">
                                    Save Email Settings
                                </button>
                            </form>
                        </div>
                    </div>

                    <!-- Data Management Tab -->
                     <div v-if="activeTab === 'data'" class="bg-white shadow-sm sm:rounded-xl overflow-hidden border border-gray-100">
                        <div class="px-8 py-6 border-b border-gray-100 bg-gray-50/30">
                            <h3 class="text-lg font-bold text-gray-900">Data Management</h3>
                            <p class="text-sm text-gray-500 mt-1">Backup and restore system database.</p>
                        </div>
                        <div class="p-8 space-y-8">
                            
                            <!-- Download Backup -->
                            <div class="bg-blue-50 rounded-xl p-6 border border-blue-100 flexitems-start md:flex-row md:items-center justify-between gap-4">
                                <div>
                                    <h4 class="text-blue-900 font-bold mb-1">Backup Database</h4>
                                    <p class="text-sm text-blue-700">Download a full backup of the system database. Keep this safe.</p>
                                </div>
                                <a :href="route('backup.download')" class="whitespace-nowrap inline-flex items-center px-4 py-2 bg-blue-600 border border-transparent rounded-lg font-semibold text-xs text-white uppercase tracking-widest hover:bg-blue-700 focus:outline-none focus:border-blue-700 focus:ring focus:ring-blue-200 active:bg-blue-600 disabled:opacity-25 transition">
                                    <svg class="w-4 h-4 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4"></path></svg>
                                    Download Backup
                                </a>
                            </div>

                            <hr class="border-gray-100">

                            <!-- Restore Database -->
                            <div>
                                <h4 class="text-gray-900 font-bold mb-3">Restore Database</h4>
                                <div class="bg-red-50 rounded-xl p-6 border border-red-100">
                                    <div class="flex items-start gap-4 mb-6">
                                        <div class="p-3 bg-red-100 rounded-full text-red-600 shrink-0">
                                            <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"></path></svg>
                                        </div>
                                        <div>
                                            <h5 class="text-red-900 font-bold text-sm uppercase tracking-wide mb-1">Danger Zone</h5>
                                            <p class="text-sm text-red-700 leading-relaxed">
                                                Restoring a database will <strong>permanently overwrite</strong> all current system data (students, teachers, settings, etc.). 
                                                This action cannot be undone automatically, although a safety file will be created on the server.
                                            </p>
                                        </div>
                                    </div>

                                    <div class="bg-white p-4 rounded-lg border border-red-200 shadow-sm">
                                        <label class="block text-sm font-bold text-gray-700 mb-2">Upload Backup File (.sqlite)</label>
                                        <div class="flex flex-col sm:flex-row gap-3">
                                            <input type="file" @change="onBackupFileChange" accept=".sqlite" class="block w-full text-sm text-gray-500
                                                file:mr-4 file:py-2 file:px-4
                                                file:rounded-lg file:border-0
                                                file:text-sm file:font-semibold
                                                file:bg-red-50 file:text-red-700
                                                hover:file:bg-red-100 cursor-pointer
                                            "/>
                                            <button @click="initiateRestore" type="button" class="whitespace-nowrap inline-flex items-center px-4 py-2 bg-red-600 border border-transparent rounded-lg font-semibold text-xs text-white uppercase tracking-widest hover:bg-red-700 focus:outline-none focus:border-red-700 focus:ring focus:ring-red-200 active:bg-red-600 disabled:opacity-25 transition">
                                                Restore Database
                                            </button>
                                        </div>
                                    </div>
                                </div>
                            </div>
                            
                            <hr class="border-gray-100">

                            <!-- System Reset -->
                             <div>
                                <h4 class="text-gray-900 font-bold mb-3">System Reset</h4>
                                <div class="bg-gray-50 rounded-xl p-6 border border-gray-200">
                                    <div class="flex items-start justify-between gap-4">
                                        <div>
                                            <h5 class="text-gray-900 font-bold text-sm uppercase tracking-wide mb-1">Factory Reset</h5>
                                            <p class="text-sm text-gray-600 leading-relaxed max-w-2xl">
                                                This will <strong>delete all data</strong> and revert the system to its initial fresh state (default admin credentials, no students/teachers). 
                                                Use this only if you want to start completely fresh.
                                            </p>
                                        </div>
                                        <button @click="initiateReset" type="button" class="shrink-0 inline-flex items-center px-4 py-2 bg-gray-800 border border-transparent rounded-lg font-semibold text-xs text-white uppercase tracking-widest hover:bg-gray-700 focus:outline-none focus:ring focus:ring-gray-300 transition">
                                            Reset System
                                        </button>
                                    </div>
                                </div>
                             </div>

                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Confirmation Modal -->
        <div v-if="confirmationModal.show" class="fixed inset-0 z-[110] overflow-y-auto" aria-labelledby="modal-title" role="dialog" aria-modal="true">
            <div class="fixed inset-0 bg-gray-900 bg-opacity-75 transition-opacity backdrop-blur-sm"></div>

            <div class="flex min-h-full items-center justify-center p-4 text-center sm:p-0">
                <div class="relative transform overflow-hidden rounded-lg bg-white text-left shadow-xl transition-all sm:my-8 sm:w-full sm:max-w-md border border-red-200">
                    <div class="bg-white px-4 pb-4 pt-5 sm:p-6 sm:pb-4">
                        <div class="sm:flex sm:items-start">
                            <div class="mx-auto flex h-12 w-12 flex-shrink-0 items-center justify-center rounded-full bg-red-100 sm:mx-0 sm:h-10 sm:w-10">
                                <svg class="h-6 w-6 text-red-600" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" aria-hidden="true">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 9v3.75m-9.303 3.376c-.866 1.5.217 3.374 1.948 3.374h14.71c1.73 0 2.813-1.874 1.948-3.374L13.949 3.378c-.866-1.5-3.032-1.5-3.898 0L2.697 16.126zM12 15.75h.007v.008H12v-.008z" />
                                </svg>
                            </div>
                            <div class="mt-3 text-center sm:ml-4 sm:mt-0 sm:text-left">
                                <h3 class="text-base font-semibold leading-6 text-gray-900" id="modal-title">{{ confirmationModal.title }}</h3>
                                <div class="mt-2">
                                    <p class="text-sm text-gray-500">
                                        {{ confirmationModal.message }}
                                    </p>
                                </div>
                                <div class="mt-4">
                                     <form @submit.prevent="submitConfirmation">
                                        <label class="block text-xs font-bold text-gray-700 uppercase mb-1">Admin Password</label>
                                        <input v-model="dataForm.admin_password" type="password" class="w-full rounded-lg border-gray-300 focus:border-red-500 focus:ring-red-500 shadow-sm" placeholder="Enter password to confirm" required ref="passwordInput">
                                        <div v-if="dataForm.errors.admin_password" class="text-red-500 text-xs mt-1">{{ dataForm.errors.admin_password }}</div>
                                        <div v-if="dataForm.errors.backup_file" class="text-red-500 text-xs mt-1">{{ dataForm.errors.backup_file }}</div>
                                        
                                        <div class="mt-5 sm:flex sm:flex-row-reverse gap-2">
                                            <button type="submit" :disabled="dataForm.processing" class="inline-flex w-full justify-center rounded-md px-3 py-2 text-sm font-semibold text-white shadow-sm sm:w-auto disabled:opacity-50" :class="confirmationModal.confirmButtonClass">
                                                {{ dataForm.processing ? 'Processing...' : confirmationModal.confirmButtonText }}
                                            </button>
                                            <button type="button" @click="confirmationModal.show = false; dataForm.reset();" class="mt-3 inline-flex w-full justify-center rounded-md bg-white px-3 py-2 text-sm font-semibold text-gray-900 shadow-sm ring-1 ring-inset ring-gray-300 hover:bg-gray-50 sm:mt-0 sm:w-auto">Cancel</button>
                                        </div>
                                     </form>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Custom Cropper Modal (Replaces external Modal component) -->
        <div v-if="showCropperModal" class="fixed inset-0 z-[100] overflow-y-auto" aria-labelledby="modal-title" role="dialog" aria-modal="true">
            <!-- Overlay -->
            <div class="fixed inset-0 bg-gray-900 bg-opacity-75 transition-opacity backdrop-blur-sm" @click="showCropperModal = false"></div>

            <!-- Modal Panel Centering -->
            <div class="flex min-h-full items-center justify-center p-4 text-center sm:p-0">
                <div class="relative transform overflow-hidden rounded-lg bg-white text-left shadow-xl transition-all sm:my-8 sm:w-full sm:max-w-2xl border border-gray-200">
                    <div class="bg-white px-4 pb-4 pt-5 sm:p-6 sm:pb-4">
                        <div class="flex justify-between items-center mb-4">
                            <h3 class="text-lg font-bold leading-6 text-gray-900" id="modal-title">Adjust School Logo</h3>
                            <button @click="showCropperModal = false" class="text-gray-400 hover:text-gray-500 transition-colors">
                                <span class="sr-only">Close</span>
                                <svg class="h-6 w-6" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
                                </svg>
                            </button>
                        </div>
                        
                        <div class="relative h-96 w-full bg-gray-100 rounded-lg overflow-hidden border border-gray-200 shadow-inner">
                            <Cropper
                                ref="cropper"
                                class="cropper h-full w-full"
                                :src="uploadedImage"
                                :stencil-props="{ aspectRatio: 1 }"
                                :image-restriction="isFitMode ? 'none' : 'stencil'"
                                :background-class="fillBackground ? 'bg-white' : 'cropper-background'"
                            />
                        </div>

                        <div class="mt-6 flex flex-col md:flex-row justify-between items-center gap-6">
                            
                            <!-- Toggles -->
                            <div class="flex flex-col gap-3 w-full md:w-auto">
                                <label class="flex items-center cursor-pointer select-none group bg-gray-50 px-3 py-2 rounded-lg border border-gray-200 hover:bg-gray-100 transition-colors">
                                    <div class="relative">
                                        <input type="checkbox" v-model="isFitMode" class="sr-only peer">
                                        <div class="w-10 h-6 bg-gray-300 rounded-full shadow-inner transition-colors peer-checked:bg-[#2c5f2d]"></div>
                                        <div class="dot absolute w-4 h-4 bg-white rounded-full shadow left-1 top-1 transition-transform peer-checked:translate-x-4"></div>
                                    </div>
                                    <span class="ml-3 text-sm font-bold text-gray-700 group-hover:text-gray-900">Fit Full Image</span>
                                </label>

                                <label class="flex items-center cursor-pointer select-none group bg-gray-50 px-3 py-2 rounded-lg border border-gray-200 hover:bg-gray-100 transition-colors">
                                    <div class="relative">
                                        <input type="checkbox" v-model="fillBackground" class="sr-only peer">
                                        <div class="w-10 h-6 bg-gray-300 rounded-full shadow-inner transition-colors peer-checked:bg-[#2c5f2d]"></div>
                                        <div class="dot absolute w-4 h-4 bg-white rounded-full shadow left-1 top-1 transition-transform peer-checked:translate-x-4"></div>
                                    </div>
                                    <span class="ml-3 text-sm font-bold text-gray-700 group-hover:text-gray-900">Add White Background</span>
                                </label>
                            </div>

                            <!-- Action Buttons -->
                            <div class="flex gap-3 w-full md:w-auto justify-end">
                                <button type="button" @click="showCropperModal = false" class="px-5 py-2.5 bg-white text-gray-700 rounded-xl hover:bg-gray-50 font-bold transition-all border border-gray-300 shadow-sm hover:shadow-md">
                                    Cancel
                                </button>
                                <button type="button" @click="applyCrop" class="px-6 py-2.5 bg-[#2c5f2d] text-white rounded-xl hover:bg-[#1e4520] font-bold shadow-md hover:shadow-lg transition-all transform active:scale-95 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-[#2c5f2d] flex items-center">
                                    <svg class="w-5 h-5 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"></path></svg>
                                    Apply Logo
                                </button>
                            </div>
                        </div>
                    </div>
                    <div class="bg-gray-50 px-4 py-3 sm:px-6 sm:flex sm:flex-row-reverse border-t border-gray-100 text-xs text-gray-400">
                        Use your mouse wheel to zoom. Drag to pan.
                    </div>
                </div>
            </div>
        </div>
    </AuthenticatedLayout>
</template>

<style>
.cropper-background {
  background-image: linear-gradient(45deg, #ccc 25%, transparent 25%), 
                    linear-gradient(-45deg, #ccc 25%, transparent 25%), 
                    linear-gradient(45deg, transparent 75%, #ccc 75%), 
                    linear-gradient(-45deg, transparent 75%, #ccc 75%);
  background-size: 20px 20px;
  background-position: 0 0, 0 10px, 10px -10px, -10px 0px;
}
</style>
