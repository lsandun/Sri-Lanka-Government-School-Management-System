<script setup>
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import { Head, useForm } from '@inertiajs/vue3';
import { ref } from 'vue';
import { Cropper } from 'vue-advanced-cropper';
import 'vue-advanced-cropper/dist/style.css';

const props = defineProps({
    settings: Object,
});

// State
const logoPreview = ref(props.settings.school_logo ? '/' + props.settings.school_logo : null);
const showCropperModal = ref(false); // Using showCropperModal as requested
const uploadedImage = ref(null);
const cropper = ref(null); // Ref for the cropper instance
const fillBackground = ref(false);
const isFitMode = ref(false);

const form = useForm({
    _method: 'POST',
    school_name: props.settings.school_name || '',
    school_address: props.settings.school_address || '',
    school_phone: props.settings.school_phone || '',
    logo: null,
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
                            <a href="#" class="flex items-center px-4 py-3 bg-green-50 text-[#2c5f2d] font-bold rounded-lg transition-colors">
                                <svg class="w-5 h-5 mr-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16m14 0h2m-2 0h-5m-9 0H3m2 0h5M9 7h1m-1 4h1m4-4h1m-1 4h1m-5 10v-5a1 1 0 011-1h2a1 1 0 011 1v5m-4 0h4"></path></svg>
                                Branding & Details
                            </a>
                            <a href="#" class="flex items-center px-4 py-3 text-gray-600 hover:bg-gray-50 rounded-lg transition-colors opacity-50 cursor-not-allowed" title="Coming Soon">
                                <svg class="w-5 h-5 mr-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z"></path></svg>
                                Security & Access
                            </a>
                            <a href="#" class="flex items-center px-4 py-3 text-gray-600 hover:bg-gray-50 rounded-lg transition-colors opacity-50 cursor-not-allowed" title="Coming Soon">
                                <svg class="w-5 h-5 mr-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 8l7.89 5.26a2 2 0 002.22 0L21 8M5 19h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z"></path></svg>
                                Email Configuration
                            </a>
                        </nav>
                    </div>
                </div>

                <!-- Right Form Area -->
                <div class="lg:w-2/3">
                    <form @submit.prevent="submit" class="bg-white shadow-sm sm:rounded-xl overflow-hidden border border-gray-100">
                        <div class="px-8 py-6 border-b border-gray-100 bg-gray-50/30">
                            <h3 class="text-lg font-bold text-gray-900">School Identity</h3>
                            <p class="text-sm text-gray-500 mt-1">Manage how your school appears in reports and the dashboard.</p>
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
                                    
                                    <!-- Change Button -->
                                    <label class="mt-3 inline-flex items-center px-4 py-2 bg-white border border-gray-300 rounded-lg font-semibold text-xs text-gray-700 uppercase tracking-widest shadow-sm hover:bg-gray-50 focus:outline-none focus:ring-2 focus:ring-[#2c5f2d] focus:ring-offset-2 disabled:opacity-25 transition ease-in-out duration-150 cursor-pointer w-full justify-center">
                                        <svg class="w-4 h-4 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 9a2 2 0 012-2h.93a2 2 0 001.664-.89l.812-1.22A2 2 0 0110.07 4h3.86a2 2 0 011.664.89l.812 1.22A2 2 0 0018.07 7H19a2 2 0 012 2v9a2 2 0 01-2 2H5a2 2 0 01-2-2V9z"></path><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 13a3 3 0 11-6 0 3 3 0 016 0z"></path></svg>
                                        Change Logo
                                        <input type="file" @change="onFileChange" accept="image/*" class="hidden" />
                                    </label>
                                </div>

                                <div class="flex-1 space-y-6 w-full">
                                     <!-- School Name -->
                                    <div>
                                        <label class="block text-sm font-bold text-gray-700 mb-1">School Name</label>
                                        <input v-model="form.school_name" type="text" class="w-full rounded-lg border-gray-300 focus:border-[#2c5f2d] focus:ring-[#2c5f2d] shadow-sm transition-colors" placeholder="e.g. Royal College">
                                        <div v-if="form.errors.school_name" class="text-red-500 text-xs mt-1">{{ form.errors.school_name }}</div>
                                    </div>

                                    <!-- Phone -->
                                    <div>
                                        <label class="block text-sm font-bold text-gray-700 mb-1">Phone Number</label>
                                        <input v-model="form.school_phone" type="text" class="w-full rounded-lg border-gray-300 focus:border-[#2c5f2d] focus:ring-[#2c5f2d] shadow-sm transition-colors" placeholder="e.g. 011-2XXXXXX">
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
