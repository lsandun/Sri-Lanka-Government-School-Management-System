<script setup>
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import { Head, Link, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';

const props = defineProps({ student: Object });
const isAdmin = computed(() => usePage().props.auth?.user?.role === 'admin');
const s = computed(() => props.student);

const age = computed(() => {
    if (!s.value.dob) return null;
    const birth = new Date(s.value.dob);
    const now = new Date();
    let y = now.getFullYear() - birth.getFullYear();
    if (now.getMonth() < birth.getMonth() || (now.getMonth() === birth.getMonth() && now.getDate() < birth.getDate())) y--;
    return y;
});
</script>

<template>
    <Head :title="s.full_name" />
    <AuthenticatedLayout>
        <template #header>Student Profile</template>

        <div class="max-w-4xl mx-auto py-6 space-y-6">
            <!-- Back Button -->
            <Link :href="route('students.index')" class="inline-flex items-center text-sm text-gray-600 hover:text-[#2c5f2d] font-medium">
                <svg class="w-4 h-4 mr-1" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 19l-7-7 7-7"/></svg>
                Back to Students
            </Link>

            <!-- Profile Card -->
            <div class="bg-white rounded-2xl shadow-sm border border-gray-100 overflow-hidden print:shadow-none print:border-none">
                <!-- Header -->
                <div class="bg-gradient-to-r from-[#2c5f2d] to-[#3a7a3b] p-6 text-white print:bg-white print:text-black print:border-b-2 print:border-gray-800">
                    <div class="flex items-center gap-6">
                        <div class="w-24 h-24 rounded-full bg-white/20 flex items-center justify-center text-3xl font-bold border-4 border-white/30 overflow-hidden print:border-gray-300">
                            <img v-if="s.photo_path" :src="s.photo_path.startsWith('/') ? s.photo_path : '/' + s.photo_path" class="w-full h-full object-cover" />
                            <span v-else>{{ s.full_name?.charAt(0) }}</span>
                        </div>
                        <div class="flex-1">
                            <h1 class="text-2xl font-bold">{{ s.full_name }}</h1>
                            <p class="text-green-100 mt-1 print:text-gray-600">Index: {{ s.index_number }}</p>
                            <div class="flex items-center gap-3 mt-2">
                                <span class="px-3 py-1 rounded-full text-xs font-bold" :class="s.status === 'Active' ? 'bg-green-400/30 text-green-100 print:bg-green-100 print:text-green-800' : 'bg-red-400/30 text-red-100 print:bg-red-100 print:text-red-800'">
                                    {{ s.status }}
                                </span>
                                <span v-if="s.grade" class="px-3 py-1 bg-white/20 rounded-full text-xs font-bold print:bg-gray-100 print:text-gray-800">Grade {{ s.grade }}{{ s.class ? ` - ${s.class}` : '' }}</span>
                                <span v-if="age" class="px-3 py-1 bg-white/20 rounded-full text-xs font-bold print:bg-gray-100 print:text-gray-800">Age: {{ age }}</span>
                            </div>
                        </div>
                        <!-- PDF Export Button -->
                        <a :href="route('students.export-profile-pdf', s.id)" class="print:hidden flex items-center gap-2 px-4 py-2 bg-white/10 hover:bg-white/20 rounded-lg transition-colors text-white font-bold text-sm" title="Download PDF Profile">
                            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 10v6m0 0l-3-3m3 3l3-3m2 8H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"></path></svg>
                            Export PDF
                        </a>
                    </div>
                </div>

                <!-- Details Grid -->
                <div class="p-6">
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-8">
                        <!-- Personal Information -->
                        <div class="space-y-4">
                            <h3 class="font-bold text-gray-800 text-sm uppercase tracking-wide border-b pb-2 flex items-center gap-2">
                                <svg class="w-4 h-4 text-[#2c5f2d]" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z"/></svg>
                                Personal Information
                            </h3>
                            <div class="space-y-3">
                                <div class="flex items-start gap-3">
                                    <div class="w-8 h-8 rounded-lg bg-blue-50 flex items-center justify-center flex-shrink-0 mt-0.5">
                                        <svg class="w-4 h-4 text-blue-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"/></svg>
                                    </div>
                                    <div>
                                        <span class="text-xs font-bold text-gray-400 uppercase">Date of Birth</span>
                                        <p class="text-sm font-medium text-gray-900">{{ s.dob || '-' }}</p>
                                    </div>
                                </div>
                                <div class="flex items-start gap-3">
                                    <div class="w-8 h-8 rounded-lg bg-purple-50 flex items-center justify-center flex-shrink-0 mt-0.5">
                                        <svg class="w-4 h-4 text-purple-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5.121 17.804A13.937 13.937 0 0112 16c2.5 0 4.847.655 6.879 1.804M15 10a3 3 0 11-6 0 3 3 0 016 0zm6 2a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                                    </div>
                                    <div>
                                        <span class="text-xs font-bold text-gray-400 uppercase">Gender</span>
                                        <p class="text-sm font-medium text-gray-900">{{ s.gender || '-' }}</p>
                                    </div>
                                </div>
                                <div class="flex items-start gap-3">
                                    <div class="w-8 h-8 rounded-lg bg-green-50 flex items-center justify-center flex-shrink-0 mt-0.5">
                                        <svg class="w-4 h-4 text-green-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17.657 16.657L13.414 20.9a1.998 1.998 0 01-2.827 0l-4.244-4.243a8 8 0 1111.314 0z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 11a3 3 0 11-6 0 3 3 0 016 0z"/></svg>
                                    </div>
                                    <div>
                                        <span class="text-xs font-bold text-gray-400 uppercase">Address</span>
                                        <p class="text-sm font-medium text-gray-900">{{ s.address || '-' }}</p>
                                    </div>
                                </div>
                                <div class="flex items-start gap-3">
                                    <div class="w-8 h-8 rounded-lg bg-amber-50 flex items-center justify-center flex-shrink-0 mt-0.5">
                                        <svg class="w-4 h-4 text-amber-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                                    </div>
                                    <div>
                                        <span class="text-xs font-bold text-gray-400 uppercase">Admission Date</span>
                                        <p class="text-sm font-medium text-gray-900">{{ s.admission_date || '-' }}</p>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Guardian / Contact -->
                        <div class="space-y-4">
                            <h3 class="font-bold text-gray-800 text-sm uppercase tracking-wide border-b pb-2 flex items-center gap-2">
                                <svg class="w-4 h-4 text-[#2c5f2d]" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 5a2 2 0 012-2h3.28a1 1 0 01.948.684l1.498 4.493a1 1 0 01-.502 1.21l-2.257 1.13a11.042 11.042 0 005.516 5.516l1.13-2.257a1 1 0 011.21-.502l4.493 1.498a1 1 0 01.684.949V19a2 2 0 01-2 2h-1C9.716 21 3 14.284 3 6V5z"/></svg>
                                Guardian / Contact
                            </h3>
                            <div class="space-y-3">
                                <div class="flex items-start gap-3">
                                    <div class="w-8 h-8 rounded-lg bg-indigo-50 flex items-center justify-center flex-shrink-0 mt-0.5">
                                        <svg class="w-4 h-4 text-indigo-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0z"/></svg>
                                    </div>
                                    <div>
                                        <span class="text-xs font-bold text-gray-400 uppercase">Guardian Name</span>
                                        <p class="text-sm font-medium text-gray-900">{{ s.guardian_name || '-' }}</p>
                                    </div>
                                </div>
                                <div class="flex items-start gap-3">
                                    <div class="w-8 h-8 rounded-lg bg-teal-50 flex items-center justify-center flex-shrink-0 mt-0.5">
                                        <svg class="w-4 h-4 text-teal-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 5a2 2 0 012-2h3.28a1 1 0 01.948.684l1.498 4.493a1 1 0 01-.502 1.21l-2.257 1.13a11.042 11.042 0 005.516 5.516l1.13-2.257a1 1 0 011.21-.502l4.493 1.498a1 1 0 01.684.949V19a2 2 0 01-2 2h-1C9.716 21 3 14.284 3 6V5z"/></svg>
                                    </div>
                                    <div>
                                        <span class="text-xs font-bold text-gray-400 uppercase">Contact Number</span>
                                        <p class="text-sm font-medium text-gray-900">{{ s.contact_number || '-' }}</p>
                                    </div>
                                </div>
                                <div class="flex items-start gap-3">
                                    <div class="w-8 h-8 rounded-lg bg-pink-50 flex items-center justify-center flex-shrink-0 mt-0.5">
                                        <svg class="w-4 h-4 text-pink-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 8l7.89 5.26a2 2 0 002.22 0L21 8M5 19h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z"/></svg>
                                    </div>
                                    <div>
                                        <span class="text-xs font-bold text-gray-400 uppercase">Parent Email</span>
                                        <p class="text-sm font-medium text-gray-900">{{ s.parent_email || '-' }}</p>
                                    </div>
                                </div>

                                <!-- Leaver Info -->
                                <div v-if="s.status === 'Left'" class="mt-4 p-4 bg-red-50 rounded-xl border border-red-200">
                                    <h4 class="text-xs font-bold text-red-600 uppercase mb-2">Leaving Details</h4>
                                    <div class="space-y-1">
                                        <p class="text-sm font-medium text-red-800">Date: {{ s.leaving_date }}</p>
                                        <p class="text-sm font-medium text-red-800">Reason: {{ s.leaving_reason }}</p>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Actions -->
                    <div v-if="isAdmin" class="mt-6 pt-6 border-t flex gap-3 print:hidden">
                        <Link :href="route('students.edit', s.id)" class="px-4 py-2 bg-[#2c5f2d] text-white rounded-lg text-sm font-bold hover:bg-[#1e4420] transition-colors">
                            Edit Student
                        </Link>
                    </div>
                </div>
            </div>
        </div>
    </AuthenticatedLayout>
</template>
