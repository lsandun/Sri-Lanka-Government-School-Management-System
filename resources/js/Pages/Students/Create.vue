<script setup>
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import { Head, useForm, Link } from '@inertiajs/vue3';
import { ref, watch, computed } from 'vue';

const photoPreview = ref(null);
const form = useForm({
    index_number: '',
    full_name: '',
    gender: '',
    dob: '',
    admission_date: new Date().toISOString().substr(0, 10),
    grade: '',
    class: '',
    parent_name: '',
    parent_email: '',
    contact_number: '',
    address: '',
    photo: null,
});

// --- Smart Form Logic ---
const primaryClasses = ['A', 'B', 'C', 'D', 'E', 'F'];
const alStreams = ['Physical Science', 'Biological Science', 'Commerce', 'Arts', 'Technology'];

// Determine available class options based on selected Grade
const availableClasses = computed(() => {
    if (!form.grade) return [];
    // Convert grade to number for comparison
    const gradeNum = parseInt(form.grade);
    
    if (gradeNum >= 1 && gradeNum <= 11) {
        return primaryClasses;
    } else if (gradeNum === 12 || gradeNum === 13) {
         return alStreams;
    }
    return [];
});

// Watch for grade changes to clear invalid class selections
watch(() => form.grade, (newGrade, oldGrade) => {
    if (newGrade !== oldGrade) {
        form.class = ''; // Reset class when grade changes
    }
});

// Auto-capitalize names (Title Case)
watch(() => form.full_name, (val) => {
    form.full_name = val.replace(/\w\S*/g, (txt) => {
        return txt.charAt(0).toUpperCase() + txt.substr(1).toLowerCase();
    });
});

watch(() => form.parent_name, (val) => {
    form.parent_name = val.replace(/\w\S*/g, (txt) => {
        return txt.charAt(0).toUpperCase() + txt.substr(1).toLowerCase();
    });
});

// Restrict phone input to numbers
const filterPhone = (event) => {
    form.contact_number = event.target.value.replace(/[^0-9]/g, '');
};

const handlePhotoUpload = (event) => {
    const file = event.target.files[0];
    if (file) {
        form.photo = file;
        const reader = new FileReader();
        reader.onload = (e) => {
            photoPreview.value = e.target.result;
        };
        reader.readAsDataURL(file);
    }
};

const submit = () => {
    form.post(route('students.store'), {
        forceFormData: true,
        onSuccess: () => form.reset(),
    });
};
</script>

<template>
    <Head title="Register Student" />

    <AuthenticatedLayout>
        <template #header>
            <div class="flex items-center">
                <Link :href="route('students.index')" class="text-gray-400 hover:text-[#2c5f2d] transition-colors mr-3 p-1 rounded-full hover:bg-green-50">
                    <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 19l-7-7m0 0l7-7m-7 7h18"></path></svg>
                </Link>
                <span class="text-xl font-bold text-gray-800">New Student Registration</span>
            </div>
        </template>

        <div class="max-w-6xl mx-auto pb-12">
            <form @submit.prevent="submit" enctype="multipart/form-data">
                <div class="bg-white overflow-hidden shadow-xl sm:rounded-2xl border border-gray-100">
                    
                    <!-- Header -->
                    <div class="px-8 py-6 border-b border-gray-100 bg-gradient-to-r from-gray-50 to-white flex justify-between items-center">
                        <div>
                             <h2 class="text-lg font-bold text-gray-900">Student Profile</h2>
                             <p class="text-sm text-gray-500 mt-1">Fill in the student's personal and academic details.</p>
                        </div>
                    </div>

                    <div class="p-8">
                        <!-- Photo Upload Section -->
                        <div class="flex flex-col sm:flex-row items-center sm:space-x-8 mb-10 pb-8 border-b border-gray-100">
                            <div class="relative group">
                                <div class="h-28 w-28 rounded-full overflow-hidden border-4 border-green-50 shadow-md">
                                    <img v-if="photoPreview" :src="photoPreview" class="h-full w-full object-cover" />
                                    <div v-else class="h-full w-full bg-gray-100 flex items-center justify-center text-gray-400">
                                        <svg class="h-12 w-12" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16l4.586-4.586a2 2 0 012.828 0L16 16m-2-2l1.586-1.586a2 2 0 012.828 0L20 14m-6-6h.01M6 20h12a2 2 0 002-2V6a2 2 0 00-2-2H6a2 2 0 00-2 2v12a2 2 0 002 2z"></path></svg>
                                    </div>
                                </div>
                                <label class="absolute bottom-0 right-0 h-8 w-8 bg-[#2c5f2d] rounded-full flex items-center justify-center text-white cursor-pointer shadow-lg hover:bg-green-700 transition">
                                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"></path></svg>
                                    <input type="file" class="hidden" @change="handlePhotoUpload" accept="image/*">
                                </label>
                            </div>
                            <div class="mt-4 sm:mt-0 text-center sm:text-left">
                                <h3 class="text-base font-bold text-gray-900">Profile Photo</h3>
                                <p class="text-sm text-gray-500">Upload a clear face image (Max 2MB)</p>
                                <div v-if="form.errors.photo" class="text-red-500 text-xs mt-1 font-medium">{{ form.errors.photo }}</div>
                            </div>
                        </div>

                        <!-- Form Grid -->
                        <div class="grid grid-cols-1 lg:grid-cols-3 gap-8">
                            
                            <!-- Section 1: Personal Details -->
                            <div class="lg:col-span-1 space-y-6">
                                <h3 class="text-md font-bold text-[#2c5f2d] border-b pb-2">01. Personal Details</h3>
                                
                                <div>
                                    <label class="block text-sm font-semibold text-gray-700 mb-2">Index Number <span class="text-red-500">*</span></label>
                                    <input v-model="form.index_number" type="text" class="w-full bg-gray-50 border border-gray-200 rounded-lg p-2.5 text-sm focus:ring-[#2c5f2d] focus:border-[#2c5f2d]" placeholder="e.g. 10250" required>
                                    <div v-if="form.errors.index_number" class="text-red-500 text-xs mt-1">{{ form.errors.index_number }}</div>
                                </div>

                                <div>
                                    <label class="block text-sm font-semibold text-gray-700 mb-2">Full Name <span class="text-red-500">*</span></label>
                                    <input v-model="form.full_name" type="text" class="w-full bg-gray-50 border border-gray-200 rounded-lg p-2.5 text-sm focus:ring-[#2c5f2d] focus:border-[#2c5f2d]" placeholder="e.g. Kasun Perera" required>
                                </div>

                                <div>
                                    <label class="block text-sm font-semibold text-gray-700 mb-2">Gender</label>
                                    <select v-model="form.gender" class="w-full bg-gray-50 border border-gray-200 rounded-lg p-2.5 text-sm focus:ring-[#2c5f2d] focus:border-[#2c5f2d]">
                                        <option value="" disabled>Select Gender</option>
                                        <option value="Male">Male</option>
                                        <option value="Female">Female</option>
                                    </select>
                                </div>

                                <div class="grid grid-cols-2 gap-4">
                                    <div>
                                        <label class="block text-sm font-semibold text-gray-700 mb-2">Date of Birth</label>
                                        <input v-model="form.dob" type="date" class="w-full bg-gray-50 border border-gray-200 rounded-lg p-2.5 text-sm focus:ring-[#2c5f2d] focus:border-[#2c5f2d]">
                                    </div>
                                    <div>
                                        <label class="block text-sm font-semibold text-gray-700 mb-2">Admission Date <span class="text-red-500">*</span></label>
                                        <input v-model="form.admission_date" type="date" class="w-full bg-gray-50 border border-gray-200 rounded-lg p-2.5 text-sm focus:ring-[#2c5f2d] focus:border-[#2c5f2d]" required>
                                    </div>
                                </div>
                            </div>

                            <!-- Section 2: Academic Details -->
                            <div class="lg:col-span-1 space-y-6">
                                <h3 class="text-md font-bold text-[#2c5f2d] border-b pb-2">02. Academic Details</h3>

                                <div class="grid grid-cols-2 gap-4">
                                    <div>
                                        <label class="block text-sm font-semibold text-gray-700 mb-2">Grade <span class="text-red-500">*</span></label>
                                        <select v-model="form.grade" class="w-full bg-gray-50 border border-gray-200 rounded-lg p-2.5 text-sm focus:ring-[#2c5f2d] focus:border-[#2c5f2d]" required>
                                            <option value="" disabled>Select</option>
                                            <option v-for="i in 13" :key="i" :value="i">Grade {{ i }}</option>
                                        </select>
                                    </div>
                                    <div>
                                        <label class="block text-sm font-semibold text-gray-700 mb-2">
                                            {{ (form.grade >= 12) ? 'Stream' : 'Class' }}
                                        </label>
                                        
                                        <!-- Smart Class Dropdown -->
                                        <select v-if="form.grade" v-model="form.class" class="w-full bg-gray-50 border border-gray-200 rounded-lg p-2.5 text-sm focus:ring-[#2c5f2d] focus:border-[#2c5f2d]">
                                            <option value="" disabled>Select {{ (form.grade >= 12) ? 'Stream' : 'Class' }}</option>
                                            <option v-for="option in availableClasses" :key="option" :value="option">
                                                {{ option }}
                                            </option>
                                        </select>
                                        
                                        <!-- Placeholder if Grade not selected -->
                                        <input v-else type="text" class="w-full bg-gray-100 border border-gray-200 rounded-lg p-2.5 text-sm cursor-not-allowed" placeholder="Select Grade First" disabled>
                                    </div>
                                </div>
                            </div>

                            <!-- Section 3: Contact & Guardian -->
                            <div class="lg:col-span-1 space-y-6">
                                <h3 class="text-md font-bold text-[#2c5f2d] border-b pb-2">03. Contact Details</h3>

                                <div>
                                    <label class="block text-sm font-semibold text-gray-700 mb-2">Parent / Guardian Name</label>
                                    <input v-model="form.parent_name" type="text" class="w-full bg-gray-50 border border-gray-200 rounded-lg p-2.5 text-sm focus:ring-[#2c5f2d] focus:border-[#2c5f2d]" placeholder="e.g. Sunil Perera">
                                </div>

                                <div>
                                    <label class="block text-sm font-semibold text-gray-700 mb-2">Contact Number</label>
                                    <input :value="form.contact_number" @input="filterPhone" type="text" maxlength="10" class="w-full bg-gray-50 border border-gray-200 rounded-lg p-2.5 text-sm focus:ring-[#2c5f2d] focus:border-[#2c5f2d]" placeholder="07XXXXXXXX or 011XXXXXXX">
                                    <p class="text-xs text-gray-400 mt-1">Format: 07XXXXXXXX or 011XXXXXXX (10 Digits)</p>
                                    <div v-if="form.errors.contact_number" class="text-red-500 text-xs mt-1">{{ form.errors.contact_number }}</div>
                                </div>
                                
                                <div>
                                    <label class="block text-sm font-semibold text-gray-700 mb-2">Email Address</label>
                                    <input v-model="form.parent_email" type="email" class="w-full bg-gray-50 border border-gray-200 rounded-lg p-2.5 text-sm focus:ring-[#2c5f2d] focus:border-[#2c5f2d]" placeholder="parent@example.com">
                                </div>

                                <div>
                                    <label class="block text-sm font-semibold text-gray-700 mb-2">Residential Address</label>
                                    <textarea v-model="form.address" rows="3" class="w-full bg-gray-50 border border-gray-200 rounded-lg p-2.5 text-sm focus:ring-[#2c5f2d] focus:border-[#2c5f2d]" placeholder="e.g. No. 123, Kandy Road, Ampara"></textarea>
                                </div>
                            </div>
                        </div>

                        <!-- Footer Actions -->
                        <div class="pt-8 mt-8 border-t border-gray-100 flex justify-end space-x-4">
                            <Link :href="route('students.index')" class="px-6 py-3 text-sm font-bold text-gray-600 bg-white border border-gray-200 rounded-xl hover:bg-gray-50 transition-colors">
                                Cancel
                            </Link>
                            <button type="submit" :disabled="form.processing" class="px-8 py-3 text-sm font-bold text-white bg-[#2c5f2d] rounded-xl hover:bg-[#1e4420] shadow-lg hover:translate-y-0.5 transition-all flex items-center">
                                <svg v-if="form.processing" class="animate-spin -ml-1 mr-2 h-4 w-4 text-white" fill="none" viewBox="0 0 24 24"><circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle><path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path></svg>
                                {{ form.processing ? 'Registering...' : 'Register Student' }}
                            </button>
                        </div>

                    </div>
                </div>
            </form>
        </div>
    </AuthenticatedLayout>
</template>
