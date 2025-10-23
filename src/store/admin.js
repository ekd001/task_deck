/**
 * SPDX-FileCopyrightText: 2024 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { AdminApi } from '../services/AdminApi.js'

const adminApi = new AdminApi()

export default {
    state: {
        adminUsers: [], // Liste des UIDs des administrateurs
        isLoading: false,
        lastFetch: null,
    },
    getters: {
        // Liste complète des administrateurs
        adminUsersList: (state) => {
            return state.adminUsers
        },
        
        // Vérifier si un utilisateur spécifique est admin
        isUserAdmin: (state) => (uid) => {
            return state.adminUsers.includes(uid)
        },
        
        // Vérifier si l'utilisateur connecté est admin
        currentUserIsAdmin: () => {
            return OC.isUserAdmin() || false
        },
        
        // Savoir si le chargement est en cours
        isAdminUsersLoading: (state) => {
            return state.isLoading
        },
        
        // Savoir quand la dernière récupération a eu lieu
        lastAdminFetch: (state) => {
            return state.lastFetch
        },
    },
    mutations: {
        // Définir la liste des administrateurs
        setAdminUsers(state, adminUsers) {
            state.adminUsers = adminUsers
        },
        
        // Ajouter un administrateur
        addAdminUser(state, uid) {
            if (!state.adminUsers.includes(uid)) {
                state.adminUsers.push(uid)
            }
        },
        
        // Retirer un administrateur
        removeAdminUser(state, uid) {
            const index = state.adminUsers.indexOf(uid)
            if (index !== -1) {
                state.adminUsers.splice(index, 1)
            }
        },
        
        // Définir l'état de chargement
        setLoading(state, isLoading) {
            state.isLoading = isLoading
        },
        
        // Définir la date de dernière récupération
        setLastFetch(state, timestamp) {
            state.lastFetch = timestamp
        },
    },
    actions: {
        // Charger la liste des administrateurs
        async loadAdminUsers({ commit, state }, forceRefresh = false) {
            // Ne pas recharger si déjà en cours
            if (state.isLoading) {
                return state.adminUsers
            }
            
            // Ne pas recharger si déjà chargé récemment (cache 5 minutes)
            const now = Date.now()
            if (!forceRefresh && state.lastFetch && (now - state.lastFetch) < 5 * 60 * 1000) {
                return state.adminUsers
            }
            
            commit('setLoading', true)
            
            try {
                const adminUsers = await adminApi.getAdminUsers()
                commit('setAdminUsers', adminUsers)
                commit('setLastFetch', now)
                return adminUsers
            } catch (error) {
                console.error('Failed to load admin users:', error)
                throw error
            } finally {
                commit('setLoading', false)
            }
        },
        
        // Forcer le rechargement de la liste
        async refreshAdminUsers({ dispatch }) {
            return await dispatch('loadAdminUsers', true)
        },
        
        // Vérifier si un utilisateur est admin (avec cache)
        async checkIfUserIsAdmin({ dispatch, getters }, uid) {
            // Si la liste n'est pas chargée, la charger d'abord
            if (getters.adminUsersList.length === 0) {
                await dispatch('loadAdminUsers')
            }
            return getters.isUserAdmin(uid)
        },
    },
}